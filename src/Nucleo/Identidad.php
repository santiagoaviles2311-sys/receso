<?php

declare(strict_types=1);

namespace Receso\Nucleo;

use Receso\Dominio\Rol;

/** Usuario que viene dentro del JWT. */
final readonly class Identidad
{
    public function __construct(public int $id, public Rol $rol, public string $nombre, public int $expira)
    {
    }
}
