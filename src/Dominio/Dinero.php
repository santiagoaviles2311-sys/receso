<?php

declare(strict_types=1);

namespace Receso\Dominio;

/**
 * El dinero se suma en centavos enteros. Con decimales, 0.1 + 0.2 no da
 * exactamente 0.3 y los totales se descuadran.
 */
final class Dinero
{
    public static function centavos(string|float|int $monto): int
    {
        return (int) round((float) $monto * 100);
    }

    public static function texto(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    /** El descuento se redondea a favor del cliente. */
    public static function porcentaje(int $centavos, int $porcentaje): int
    {
        return intdiv($centavos * $porcentaje + 99, 100);
    }
}
