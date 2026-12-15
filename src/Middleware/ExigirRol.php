<?php

declare(strict_types=1);

namespace Receso\Middleware;

use Receso\Dominio\Rol;
use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;

/** Solo deja pasar a ciertos roles. Va siempre despues de Autenticar. */
final class ExigirRol implements Middleware
{
    /** @var list<Rol> */
    private readonly array $roles;

    public function __construct(Rol ...$roles)
    {
        $this->roles = array_values($roles);
    }

    public function procesar(Peticion $peticion, callable $siguiente): Respuesta
    {
        if (!in_array($peticion->quien()->rol, $this->roles, true)) {
            throw ErrorHttp::prohibido('Tu rol no puede hacer esto.');
        }
        return $siguiente($peticion);
    }
}
