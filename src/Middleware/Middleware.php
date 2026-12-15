<?php

declare(strict_types=1);

namespace Receso\Middleware;

use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;

/** Una capa entre el router y el controlador. */
interface Middleware
{
    /** @param callable(Peticion): Respuesta $siguiente */
    public function procesar(Peticion $peticion, callable $siguiente): Respuesta;
}
