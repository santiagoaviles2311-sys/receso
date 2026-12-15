<?php

declare(strict_types=1);

namespace Receso\Controladores;

use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Servicios\PagoServicio;

/** POST /webhooks/pagos. No usa JWT: quien llama es el banco y se identifica con su firma. */
final class WebhookControlador
{
    public function __construct(private readonly PagoServicio $pagos)
    {
    }

    public function pagos(Peticion $peticion): Respuesta
    {
        // Se firma el cuerpo exacto que llego, no el JSON ya interpretado
        $r = $this->pagos->recibir($peticion->cuerpo, $peticion->cabecera('x-signature'), $peticion->ip);
        return Respuesta::json(['resultado' => $r['resultado'], 'mensaje' => $r['mensaje']], $r['codigo']);
    }
}
