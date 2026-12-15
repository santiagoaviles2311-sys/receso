<?php

declare(strict_types=1);

namespace Receso\Dominio;

enum Rol: string
{
    case Cliente = 'cliente';
    case Restaurante = 'restaurante';
    case Repartidor = 'repartidor';
    case Admin = 'admin';

    /** @return list<string> */
    public static function todos(): array
    {
        return array_column(self::cases(), 'value');
    }
}
