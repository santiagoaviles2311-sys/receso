<?php

declare(strict_types=1);

namespace Receso\TiempoReal;

use Receso\Nucleo\BaseDatos;

/**
 * Deja el aviso en la tabla "eventos"; el servidor WebSocket lo lee y lo
 * reparte. Como se guarda en la misma transaccion que el pedido, nunca sale
 * un aviso de un cambio que al final no ocurrio.
 */
final class PublicadorTabla implements Publicador
{
    public function __construct(private readonly BaseDatos $bd)
    {
    }

    public function publicar(string $canal, string $tipo, array $datos): void
    {
        $this->bd->ejecutar(
            'INSERT INTO eventos (canal, tipo, datos) VALUES (?, ?, ?)',
            [$canal, $tipo, json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]
        );
    }
}
