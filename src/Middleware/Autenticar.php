<?php

declare(strict_types=1);

namespace Receso\Middleware;

use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Repositorios\UsuarioRepositorio;
use Receso\Seguridad\Jwt;

/** Lee el JWT de "Authorization: Bearer ..." y averigua quien es. */
final class Autenticar implements Middleware
{
    public function __construct(private readonly Jwt $jwt, private readonly UsuarioRepositorio $usuarios)
    {
    }

    public function procesar(Peticion $peticion, callable $siguiente): Respuesta
    {
        if (!preg_match('/^Bearer\s+(\S+)$/i', $peticion->cabecera('authorization'), $partes)) {
            throw ErrorHttp::noAutenticado();
        }
        $identidad = $this->jwt->leer($partes[1]);

        // Un JWT sirve hasta que vence. Por eso tambien se pregunta si la cuenta
        // sigue activa: si el admin la desactiva, deja de funcionar al instante.
        if (!$this->usuarios->sigueActivo($identidad->id, $identidad->rol)) {
            throw ErrorHttp::noAutenticado('Esta cuenta está desactivada.');
        }
        $peticion->identidad = $identidad;
        return $siguiente($peticion);
    }
}
