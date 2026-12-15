<?php

declare(strict_types=1);

namespace Receso\Tests\Unidad;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Receso\Dominio\EstadoPedido as E;

#[TestDox('Máquina de estados')]
final class EstadoPedidoTest extends TestCase
{
    /** @return iterable<string, array{E, E}> */
    public static function permitidos(): iterable
    {
        yield 'el banco aprueba' => [E::PendientePago, E::Pagado];
        yield 'el banco rechaza' => [E::PendientePago, E::PagoFallido];
        yield 'se intenta pagar otra vez' => [E::PagoFallido, E::PendientePago];
        yield 'el cliente cancela antes de pagar' => [E::PendientePago, E::Cancelado];
        yield 'la cafetería acepta' => [E::Pagado, E::Aceptado];
        yield 'la cafetería rechaza' => [E::Pagado, E::Rechazado];
        yield 'empieza la cocina' => [E::Aceptado, E::EnPreparacion];
        yield 'queda listo' => [E::EnPreparacion, E::Listo];
        yield 'sale a entregarse' => [E::Listo, E::EnCamino];
        yield 'se entrega' => [E::EnCamino, E::Entregado];
    }

    #[DataProvider('permitidos')]
    #[TestDox('Se permite: $_dataName')]
    public function testPermite(E $de, E $a): void
    {
        self::assertTrue($de->puedePasarA($a));
    }

    /** @return iterable<string, array{E, E}> */
    public static function prohibidos(): iterable
    {
        yield 'cocinar sin haber cobrado' => [E::PendientePago, E::Aceptado];
        yield 'saltarse la cocina' => [E::Pagado, E::Listo];
        yield 'entregar sin haber salido' => [E::Listo, E::Entregado];
        yield 'devolver un pedido a un paso anterior' => [E::Listo, E::EnPreparacion];
        yield 'cancelar lo que ya se cocina' => [E::EnPreparacion, E::Cancelado];
        yield 'revivir un pedido entregado' => [E::Entregado, E::Pagado];
        yield 'pagar un pedido cancelado' => [E::Cancelado, E::Pagado];
    }

    #[DataProvider('prohibidos')]
    #[TestDox('Se prohíbe: $_dataName')]
    public function testProhibe(E $de, E $a): void
    {
        self::assertFalse($de->puedePasarA($a));
    }

    #[TestDox('Solo entregado, rechazado y cancelado son finales')]
    public function testFinales(): void
    {
        $finales = array_filter(E::cases(), fn (E $e): bool => $e->esFinal());
        self::assertEqualsCanonicalizing([E::Entregado, E::Rechazado, E::Cancelado], array_values($finales));
    }

    #[TestDox('Ningún rol puede marcar un pedido como pagado')]
    public function testPagadoSoloPorWebhook(): void
    {
        self::assertSame([], E::Pagado->loPone());
        self::assertSame([], E::PagoFallido->loPone());
    }
}
