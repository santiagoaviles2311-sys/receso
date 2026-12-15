<?php

declare(strict_types=1);

namespace Receso\Tests\Unidad;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Receso\Dominio\Dinero;

#[TestDox('Dinero')]
final class DineroTest extends TestCase
{
    #[TestDox('Suma en centavos enteros, sin errores de decimales')]
    public function testCentavos(): void
    {
        self::assertSame(30, Dinero::centavos('0.10') + Dinero::centavos('0.20'));
        self::assertSame(1999, Dinero::centavos(19.99));
        self::assertSame('0.30', Dinero::texto(30));
    }

    #[TestDox('Calcula el descuento de un cupón')]
    public function testPorcentaje(): void
    {
        self::assertSame(125, Dinero::porcentaje(625, 20));
        self::assertSame(0, Dinero::porcentaje(625, 0));
    }
}
