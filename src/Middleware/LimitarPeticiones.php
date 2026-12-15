<?php

declare(strict_types=1);

namespace Receso\Middleware;

use Receso\Nucleo\Config;
use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Seguridad\Limite;

/**
 * Maximo de peticiones por minuto. Con sesion se cuenta por usuario; sin
 * sesion se cuenta por IP, con mas margen porque un salon entero puede
 * compartir la misma.
 */
final class LimitarPeticiones implements Middleware
{
    public function __construct(private readonly Limite $limite)
    {
    }

    public function procesar(Peticion $peticion, callable $siguiente): Respuesta
    {
        $maximo = Config::entero('LIMITE_POR_MINUTO', 60);
        $clave = "usuario:{$peticion->identidad?->id}";
        if ($peticion->identidad === null) {
            $maximo *= 4;
            $clave = "ip:$peticion->ip";
        }
        $van = $this->limite->contar($clave, 60);
        if ($van > $maximo) {
            throw new ErrorHttp(429, 'demasiadas_peticiones', 'Vas muy rápido. Espera un momento.', [
                'espera_segundos' => 60 - time() % 60,
            ]);
        }
        $respuesta = $siguiente($peticion);
        $respuesta->cabeceras['X-RateLimit-Limit'] = (string) $maximo;
        $respuesta->cabeceras['X-RateLimit-Remaining'] = (string) ($maximo - $van);
        return $respuesta;
    }
}
