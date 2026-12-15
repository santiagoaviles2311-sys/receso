<?php

declare(strict_types=1);

namespace Receso\Repositorios;

use Receso\Nucleo\BaseDatos;

final class CuponRepositorio
{
    public function __construct(private readonly BaseDatos $bd)
    {
    }

    /**
     * Cupon vigente y con usos libres, o null. Los pedidos cancelados y
     * rechazados no gastan el cupon. Dentro de una transaccion bloquea la
     * fila, para que dos personas no usen a la vez el ultimo.
     *
     * @return array<string, mixed>|null
     */
    public function vigente(string $codigo, bool $bloquear = false): ?array
    {
        return $this->bd->fila(
            'SELECT c.id, c.codigo, c.porcentaje, c.vence_en FROM cupones c
             WHERE c.codigo = ? AND c.vence_en >= CURDATE()
               AND c.usos_max > (SELECT COUNT(*) FROM pedidos p
                                 WHERE p.cupon_id = c.id AND p.estado NOT IN ("CANCELADO", "RECHAZADO"))'
            . ($bloquear ? ' FOR UPDATE' : ''),
            [$codigo]
        );
    }
}
