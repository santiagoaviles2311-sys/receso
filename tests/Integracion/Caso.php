<?php

declare(strict_types=1);

namespace Receso\Tests\Integracion;

use PDO;
use PHPUnit\Framework\TestCase;
use Receso\Aplicacion;
use Receso\Nucleo\BaseDatos;
use Receso\Nucleo\Contenedor;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Seguridad\Jwt;
use Receso\Servicios\Banco;
use Receso\TiempoReal\Publicador;
use ReflectionProperty;

/**
 * Base de las pruebas de integracion: mandan una peticion a la aplicacion
 * completa (rutas, middleware, servicios y MySQL), solo que sin Apache.
 * Cada prueba corre dentro de una transaccion que al final se deshace.
 */
abstract class Caso extends TestCase
{
    protected BaseDatos $bd;
    protected ?Publicador $publicador = null;
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->bd = new BaseDatos();
        $pdo = (new ReflectionProperty(BaseDatos::class, 'pdo'))->getValue($this->bd);
        self::assertInstanceOf(PDO::class, $pdo);
        $this->pdo = $pdo;
        $this->pdo->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->pdo->rollBack();
    }

    /**
     * @param array<string, mixed> $datos
     * @param array<string, string> $cabeceras
     * @param array<string, string> $cookies
     */
    protected function pedir(
        string $metodo,
        string $ruta,
        array $datos = [],
        string $correo = '',
        array $cabeceras = [],
        array $cookies = [],
        ?string $cuerpo = null,
    ): Respuesta {
        if ($correo !== '') {
            $cabeceras['authorization'] = 'Bearer ' . $this->token($correo);
        }
        $contenedor = new Contenedor();
        $contenedor->poner(BaseDatos::class, $this->bd);
        if ($this->publicador !== null) {
            $contenedor->poner(Publicador::class, $this->publicador);
        }
        $partes = explode('?', $ruta, 2);
        parse_str($partes[1] ?? '', $consulta);
        $consulta = array_combine(array_map(strval(...), array_keys($consulta)), $consulta);
        return (new Aplicacion($contenedor))->atender(new Peticion(
            $metodo,
            $partes[0],
            $consulta,
            $datos,
            $cabeceras,
            $cookies,
            cuerpo: $cuerpo ?? (string) json_encode($datos),
        ));
    }

    protected function token(string $correo): string
    {
        $u = $this->bd->fila('SELECT id, rol, nombre FROM usuarios WHERE correo = ?', ["$correo@receso.test"]);
        self::assertNotNull($u, "No existe $correo en los datos de prueba");
        return (new Jwt())->crear(['id' => (int) $u['id'], 'rol' => $u['rol'], 'nombre' => $u['nombre']]);
    }

    /** @param array<string, mixed> $cambios */
    protected function crearPedido(array $cambios = []): Respuesta
    {
        return $this->pedir('POST', '/api/v1/pedidos', $cambios + [
            'restaurante_id' => 1,
            'direccion_id' => 1,
            'items' => [['producto_id' => 5, 'cantidad' => 1], ['producto_id' => 1, 'cantidad' => 2]],
            'timbre_minutos' => 20,
        ], 'valeria');
    }

    /** Crea un pedido de Valeria en Fonda La Pausa y lo deja en el estado pedido. */
    protected function pedidoEn(string $estado): int
    {
        $id = (int) $this->crearPedido()->leerJson()['datos']['id'];
        $this->bd->ejecutar('UPDATE pedidos SET estado = ?, repartidor_id = ? WHERE id = ?', [
            $estado,
            in_array($estado, ['EN_CAMINO', 'ENTREGADO'], true) ? $this->idDe('kevin') : null,
            $id,
        ]);
        return $id;
    }

    protected function idDe(string $correo): int
    {
        return (int) $this->bd->valor('SELECT id FROM usuarios WHERE correo = ?', ["$correo@receso.test"]);
    }

    protected function estadoDe(int $pedido): string
    {
        return (string) $this->bd->valor('SELECT estado FROM pedidos WHERE id = ?', [$pedido]);
    }

    /** @param array<string, string> $cambios */
    protected function webhook(int $pedido, array $cambios = [], ?string $firma = null): Respuesta
    {
        $pago = (array) $this->bd->fila(
            'SELECT referencia, monto FROM pagos WHERE pedido_id = ? ORDER BY id DESC LIMIT 1',
            [$pedido]
        );
        $cuerpo = (string) json_encode($cambios + [
            'evento_id' => 'evt_' . bin2hex(random_bytes(8)),
            'tipo' => 'pago.aprobado',
            'referencia' => $pago['referencia'],
            'monto' => $pago['monto'],
        ]);
        $firma ??= 'sha256=' . Banco::firmar($cuerpo);
        return $this->pedir('POST', '/webhooks/pagos', cabeceras: ['x-signature' => $firma], cuerpo: $cuerpo);
    }
}
