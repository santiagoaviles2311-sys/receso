<?php

declare(strict_types=1);

namespace Receso\TiempoReal;

/**
 * Puente entre la API y el WebSocket. Es una interfaz para poder cambiar el
 * medio (una tabla, Redis...) sin tocar los servicios, y para usar un doble
 * en las pruebas.
 */
interface Publicador
{
    /** @param array<string, mixed> $datos */
    public function publicar(string $canal, string $tipo, array $datos): void;
}
