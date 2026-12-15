<?php

declare(strict_types=1);

namespace Receso\Tests\Integracion;

use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Webhook del banco')]
final class WebhookTest extends Caso
{
    private function anotado(string $resultado): int
    {
        return (int) $this->bd->valor('SELECT COUNT(*) FROM webhook_eventos WHERE resultado = ?', [$resultado]);
    }

    #[TestDox('Con firma válida, el pedido pasa a PAGADO')]
    public function testFirmaValida(): void
    {
        $id = $this->pedidoEn('PENDIENTE_PAGO');
        $r = $this->webhook($id);
        self::assertSame([200, 'procesado'], [$r->estado, $r->leerJson()['resultado']]);
        self::assertSame('PAGADO', $this->estadoDe($id));
    }

    #[TestDox('Con firma falsa responde 401, no cambia nada y queda anotado')]
    public function testFirmaInvalida(): void
    {
        $id = $this->pedidoEn('PENDIENTE_PAGO');
        $antes = $this->anotado('firma_invalida');
        foreach (['sha256=' . str_repeat('0', 64), 'sha256=', '', 'basura'] as $firma) {
            self::assertSame(401, $this->webhook($id, firma: $firma)->estado);
        }
        self::assertSame('PENDIENTE_PAGO', $this->estadoDe($id));
        self::assertSame($antes + 4, $this->anotado('firma_invalida'));
    }

    #[TestDox('El mismo evento dos veces se cobra una sola vez')]
    public function testDuplicado(): void
    {
        $id = $this->pedidoEn('PENDIENTE_PAGO');
        $evento = ['evento_id' => 'evt_repetido_001'];
        self::assertSame('procesado', $this->webhook($id, $evento)->leerJson()['resultado']);
        $r = $this->webhook($id, $evento);
        self::assertSame([200, 'duplicado'], [$r->estado, $r->leerJson()['resultado']]);
        self::assertSame(1, (int) $this->bd->valor(
            "SELECT COUNT(*) FROM pedidos_historial WHERE pedido_id = ? AND a_estado = 'PAGADO'",
            [$id]
        ));
    }

    #[TestDox('Una firma falsa no puede quemar el número de un evento bueno')]
    public function testEventoQuemado(): void
    {
        $id = $this->pedidoEn('PENDIENTE_PAGO');
        $evento = ['evento_id' => 'evt_importante_1'];
        self::assertSame(401, $this->webhook($id, $evento, 'sha256=mala')->estado);
        self::assertSame('procesado', $this->webhook($id, $evento)->leerJson()['resultado']);
    }

    #[TestDox('Rechaza un monto distinto al del pedido')]
    public function testMontoDistinto(): void
    {
        $id = $this->pedidoEn('PENDIENTE_PAGO');
        self::assertSame(422, $this->webhook($id, ['monto' => '0.01'])->estado);
        self::assertSame('PENDIENTE_PAGO', $this->estadoDe($id));
    }

    #[TestDox('Si el banco rechaza, el cliente puede intentarlo otra vez')]
    public function testRechazadoYReintento(): void
    {
        $id = $this->pedidoEn('PENDIENTE_PAGO');
        $this->webhook($id, ['tipo' => 'pago.rechazado']);
        self::assertSame('PAGO_FALLIDO', $this->estadoDe($id));
        $r = $this->pedir('POST', "/api/v1/pedidos/$id/pago", correo: 'valeria');
        self::assertSame('PENDIENTE_PAGO', $r->leerJson()['datos']['estado']);
        $this->webhook($id);
        self::assertSame('PAGADO', $this->estadoDe($id));
    }

    #[TestDox('Si se canceló mientras pagaba, el dinero se devuelve')]
    public function testCanceladoMientrasPagaba(): void
    {
        $id = $this->pedidoEn('PENDIENTE_PAGO');
        $this->pedir('PATCH', "/api/v1/pedidos/$id/estado", ['estado' => 'CANCELADO'], 'valeria');
        self::assertSame(200, $this->webhook($id)->estado);
        self::assertSame('CANCELADO', $this->estadoDe($id));
        self::assertSame('reembolsado', $this->bd->valor('SELECT estado FROM pagos WHERE pedido_id = ?', [$id]));
    }
}
