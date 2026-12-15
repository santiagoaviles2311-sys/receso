<?php

declare(strict_types=1);

namespace Receso\Tests\Integracion;

use PHPUnit\Framework\Attributes\TestDox;
use Receso\Nucleo\Config;

#[TestDox('API')]
final class ApiTest extends Caso
{
    #[TestDox('Pagina las listas y dice cuántas páginas hay')]
    public function testPaginacion(): void
    {
        $r = $this->pedir('GET', '/api/v1/pedidos?pagina=2&por_pagina=5', correo: 'admin')->leerJson();
        self::assertCount(5, $r['datos']);
        self::assertSame(['pagina' => 2, 'por_pagina' => 5, 'total' => 13, 'paginas' => 3], $r['paginacion']);
    }

    #[TestDox('Distingue entre ruta que no existe (404) y método equivocado (405)')]
    public function testRutas(): void
    {
        self::assertSame(404, $this->pedir('GET', '/api/v1/nada')->estado);
        $r = $this->pedir('DELETE', '/api/v1/pedidos');
        self::assertSame(405, $r->estado);
        self::assertStringContainsString('POST', $r->cabeceras['Allow']);
    }

    #[TestDox('Un intento de inyección SQL se busca como texto y no encuentra nada')]
    public function testInyeccion(): void
    {
        $r = $this->pedir('GET', '/api/v1/restaurantes?buscar=' . urlencode("' OR '1'='1"));
        self::assertSame([], $r->leerJson()['datos']);
    }

    #[TestDox('Pasado el límite por minuto responde 429')]
    public function testLimite(): void
    {
        Config::poner('LIMITE_POR_MINUTO', '3');
        try {
            $estados = array_map(fn (): int => $this->pedir('GET', '/api/v1/pedidos', correo: 'valeria')->estado, range(1, 5));
        } finally {
            Config::poner('LIMITE_POR_MINUTO', '60');
        }
        // Si justo cambia el minuto a mitad de la prueba, la cuenta vuelve a empezar
        self::assertContains(200, $estados);
        self::assertTrue(in_array(429, $estados, true) || (int) date('s') < 2);
    }

    #[TestDox('El dueño cambia su menú, pero no el de otra cafetería')]
    public function testMenuAjeno(): void
    {
        self::assertSame(200, $this->pedir('PUT', '/api/v1/productos/5', ['precio' => 4], 'rosa')->estado);
        self::assertSame(403, $this->pedir('PUT', '/api/v1/productos/5', ['precio' => 4], 'ivan')->estado);
        self::assertSame(422, $this->pedir('PUT', '/api/v1/productos/5', ['precio' => -1], 'rosa')->estado);
    }

    #[TestDox('Cambiar un precio no altera los pedidos ya hechos')]
    public function testPrecioHistorico(): void
    {
        $id = $this->pedidoEn('PAGADO');
        $this->pedir('PUT', '/api/v1/productos/5', ['precio' => 99], 'rosa');
        $p = $this->pedir('GET', "/api/v1/pedidos/$id", correo: 'valeria')->leerJson()['datos'];
        self::assertEqualsWithDelta(7.0, $p['total'], 0.001);
    }

    #[TestDox('openapi.yaml documenta exactamente las rutas que existen')]
    public function testOpenApi(): void
    {
        $raiz = dirname(__DIR__, 2);
        preg_match_all("/\\\$api\\('(\\w+)', '([^']+)'/", (string) file_get_contents("$raiz/src/Aplicacion.php"), $m);
        $reales = array_map(fn (string $v, string $r): string => "$v /api/v1$r", $m[1], $m[2]);
        $reales[] = 'POST /webhooks/pagos';

        $escritas = [];
        $ruta = '';
        foreach (file("$raiz/public/docs/openapi.yaml", FILE_IGNORE_NEW_LINES) ?: [] as $linea) {
            if (preg_match('#^  (/\S+):$#', $linea, $m)) {
                $ruta = $m[1];
            } elseif (preg_match('/^    (get|post|put|patch|delete):$/', $linea, $m)) {
                $escritas[] = strtoupper($m[1]) . " $ruta";
            }
        }
        self::assertEqualsCanonicalizing($reales, $escritas);
    }

    #[TestDox('Están las 11 tablas que pide el proyecto')]
    public function testTablas(): void
    {
        $hay = array_column($this->bd->filas('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()'), 't');
        self::assertSame([], array_diff([
            'usuarios', 'restaurantes', 'categorias', 'productos', 'direcciones', 'pedidos', 'pedidos_detalle',
            'pedidos_historial', 'pagos', 'webhook_eventos', 'ubicaciones_repartidor',
        ], $hay));
    }
}
