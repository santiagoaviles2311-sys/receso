<?php

declare(strict_types=1);

namespace Receso\Tests\Integracion;

use PHPUnit\Framework\Attributes\TestDox;
use Receso\TiempoReal\Publicador;

#[TestDox('Avisos en vivo')]
final class AvisosTest extends Caso
{
    /** @var list<string> */
    private array $avisos = [];

    private function escuchar(): void
    {
        $publicador = $this->createMock(Publicador::class);
        $publicador->method('publicar')->willReturnCallback(function (string $canal, string $tipo): void {
            $this->avisos[] = "$canal $tipo";
        });
        $this->publicador = $publicador;
    }

    #[TestDox('Al cambiar de estado llama al Publicador con el canal del pedido')]
    public function testCanalDelPedido(): void
    {
        $id = $this->pedidoEn('PAGADO');
        $publicador = $this->createMock(Publicador::class);
        $publicador->expects(self::exactly(3))->method('publicar')->with(
            self::logicalOr("pedido.$id", 'restaurante.1', 'admin'),
            self::logicalOr('EstadoPedidoActualizado', 'IndicadoresActualizados'),
            ['pedido_id' => $id, 'estado' => 'ACEPTADO', 'anterior' => 'PAGADO']
        );
        $this->publicador = $publicador;
        $this->pedir('PATCH', "/api/v1/pedidos/$id/estado", ['estado' => 'ACEPTADO'], 'rosa');
    }

    #[TestDox('Al pagarse le avisa a la cafetería correcta')]
    public function testNuevoPedido(): void
    {
        $id = $this->pedidoEn('PENDIENTE_PAGO');
        $this->escuchar();
        $this->webhook($id);
        self::assertContains('restaurante.1 NuevoPedido', $this->avisos);
        self::assertContains("pedido.$id EstadoPedidoActualizado", $this->avisos);
        self::assertContains('admin WebhookRecibido', $this->avisos);
    }

    #[TestDox('Al quedar listo les avisa a los repartidores')]
    public function testDisponible(): void
    {
        $id = $this->pedidoEn('EN_PREPARACION');
        $this->escuchar();
        $this->pedir('PATCH', "/api/v1/pedidos/$id/estado", ['estado' => 'LISTO'], 'rosa');
        self::assertContains('repartidores PedidoDisponible', $this->avisos);
    }

    #[TestDox('La ubicación solo se publica en el canal de ese pedido')]
    public function testUbicacion(): void
    {
        $id = $this->pedidoEn('EN_CAMINO');
        $this->escuchar();
        $this->pedir('POST', "/api/v1/pedidos/$id/ubicacion", ['lat' => 9.02, 'lng' => -79.53], 'kevin');
        self::assertSame(["pedido.$id UbicacionRepartidor"], $this->avisos);
    }

    #[TestDox('Un cambio rechazado no avisa a nadie')]
    public function testSinAviso(): void
    {
        $id = $this->pedidoEn('PAGADO');
        $this->escuchar();
        $this->pedir('PATCH', "/api/v1/pedidos/$id/estado", ['estado' => 'LISTO'], 'rosa');
        self::assertSame([], $this->avisos);
    }
}
