<?php

declare(strict_types=1);

namespace Receso\Tests\Integracion;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Receso\Nucleo\BaseDatos;
use Receso\Seguridad\Jwt;
use Receso\TiempoReal\PublicadorTabla;
use Receso\TiempoReal\ServidorWs;

/** Los pedidos 10 a 13 y sus dueños vienen de database/seed.sql. */
#[TestDox('Servidor WebSocket')]
final class ServidorWsTest extends TestCase
{
    private BaseDatos $bd;
    private PublicadorTabla $publicador;

    protected function setUp(): void
    {
        error_reporting(E_ALL & ~E_DEPRECATED);
        $this->expectOutputRegex('//');
        $this->bd = new BaseDatos();
        $this->publicador = new PublicadorTabla($this->bd);
        $this->bd->ejecutar('TRUNCATE eventos');
    }

    protected function tearDown(): void
    {
        error_reporting(E_ALL);
        $this->bd->ejecutar('TRUNCATE eventos');
    }

    private function conectar(ServidorWs $servidor, int $id, string $rol, string ...$canales): Navegador
    {
        $navegador = new Navegador();
        $servidor->onOpen($navegador);
        $token = (new Jwt())->crear(['id' => $id, 'rol' => $rol, 'nombre' => 'Prueba']);
        $servidor->onMessage($navegador, (string) json_encode(['tipo' => 'autenticar', 'token' => $token]));
        foreach ($canales as $canal) {
            $servidor->onMessage($navegador, (string) json_encode(['tipo' => 'suscribir', 'canal' => $canal]));
        }
        return $navegador;
    }

    #[TestDox('Cada quien solo puede escuchar sus canales')]
    public function testCanalesPrivados(): void
    {
        $servidor = new ServidorWs();
        $cliente = $this->conectar($servidor, 8, 'cliente', 'pedido.10', 'pedido.11', 'admin', 'restaurante.1');
        self::assertSame(['autenticado', 'suscrito', 'rechazado', 'rechazado', 'rechazado'], $cliente->tipos());
        $rosa = $this->conectar($servidor, 3, 'restaurante', 'restaurante.1', 'restaurante.2', 'repartidores');
        self::assertSame(['autenticado', 'suscrito', 'rechazado', 'rechazado'], $rosa->tipos());
    }

    #[TestDox('El aviso llega a quien escucha ese canal y a nadie más')]
    public function testReparte(): void
    {
        $servidor = new ServidorWs();
        $rosa = $this->conectar($servidor, 3, 'restaurante', 'restaurante.1');
        $ivan = $this->conectar($servidor, 4, 'restaurante', 'restaurante.2');
        $this->publicador->publicar('restaurante.1', 'NuevoPedido', ['pedido_id' => 12]);
        $servidor->repartir();
        $servidor->repartir();
        self::assertSame(['autenticado', 'suscrito', 'NuevoPedido'], $rosa->tipos());
        self::assertSame(['autenticado', 'suscrito'], $ivan->tipos());
    }

    #[TestDox('No repite avisos de antes de arrancar')]
    public function testNoRepite(): void
    {
        $this->publicador->publicar('admin', 'Viejo', []);
        $servidor = new ServidorWs();
        $admin = $this->conectar($servidor, 1, 'admin', 'admin');
        $this->publicador->publicar('admin', 'Nuevo', []);
        $servidor->repartir();
        $servidor->repartir();
        self::assertSame(['autenticado', 'suscrito', 'Nuevo'], $admin->tipos());
    }

    #[TestDox('Sigue funcionando si se reinician los datos con el servidor encendido')]
    public function testReinicio(): void
    {
        $this->publicador->publicar('admin', 'Uno', []);
        $this->publicador->publicar('admin', 'Dos', []);
        $servidor = new ServidorWs();
        $admin = $this->conectar($servidor, 1, 'admin', 'admin');
        $this->bd->ejecutar('TRUNCATE eventos');
        $this->publicador->publicar('admin', 'DespuesDelReinicio', []);
        $servidor->repartir();
        self::assertContains('DespuesDelReinicio', $admin->tipos());
    }

    #[TestDox('Cierra la conexión si el token es falso o viene de otra página')]
    public function testIntrusos(): void
    {
        $servidor = new ServidorWs();
        $falso = new Navegador();
        $servidor->onOpen($falso);
        $servidor->onMessage($falso, '{"tipo":"autenticar","token":"a.b.c"}');
        self::assertTrue($falso->cerrado);

        $ajeno = new Navegador('http://otra-pagina.example');
        $servidor->onOpen($ajeno);
        self::assertTrue($ajeno->cerrado);
    }
}
