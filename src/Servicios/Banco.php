<?php

declare(strict_types=1);

namespace Receso\Servicios;

use Receso\Nucleo\Config;

/** Lo que Receso y el banco acordaron: como se firma cada mensaje. */
final class Banco
{
    /**
     * Enlace de pago. El monto va firmado, asi el cliente no puede cambiarlo
     * en la barra de direcciones.
     */
    public static function enlace(string $referencia, string $monto, int $pedidoId): string
    {
        $datos = ['ref' => $referencia, 'monto' => $monto, 'volver' => "/cliente#pedido/$pedidoId"];
        $datos['firma'] = self::firmar(implode('|', $datos));
        return Config::texto('BANCO_URL', '/banco') . '/?' . http_build_query($datos);
    }

    public static function firmar(string $texto): string
    {
        return hash_hmac('sha256', $texto, Config::texto('BANCO_SECRETO'));
    }

    /** hash_equals tarda siempre lo mismo: no da pistas de que tan cerca esta la firma. */
    public static function firmaCorrecta(string $cuerpo, string $cabecera): bool
    {
        return hash_equals('sha256=' . self::firmar($cuerpo), $cabecera);
    }
}
