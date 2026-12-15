<?php

declare(strict_types=1);

namespace Receso\Seguridad;

use Receso\Nucleo\Config;
use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Peticion;

/**
 * Token CSRF para lo que se apoya en cookies (entrar, renovar y salir).
 * El navegador guarda una semilla en una cookie y la pagina lleva su firma.
 * Otra pagina puede provocar el envio de la cookie, pero no conoce la firma.
 */
final class Csrf
{
    public const COOKIE = 'receso_csrf';

    public static function token(string $semilla): string
    {
        return hash_hmac('sha256', "csrf|$semilla", Config::texto('JWT_SECRETO'));
    }

    /** Postman y las apps no mandan cookies, asi que no corren este riesgo. */
    public static function revisar(Peticion $peticion): void
    {
        if ($peticion->cookies === []) {
            return;
        }
        $esperado = self::token($peticion->cookies[self::COOKIE] ?? '');
        if (!hash_equals($esperado, $peticion->cabecera('x-csrf-token'))) {
            throw new ErrorHttp(403, 'csrf', 'La página venció. Recárgala e inténtalo de nuevo.');
        }
    }
}
