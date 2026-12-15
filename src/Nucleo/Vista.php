<?php

declare(strict_types=1);

namespace Receso\Nucleo;

/** Plantillas en PHP puro. La funcion $e() escapa todo lo que se imprime (XSS). */
final class Vista
{
    /** @param array<string, mixed> $datos */
    public static function mostrar(string $nombre, array $datos = [], int $estado = 200): Respuesta
    {
        $datos['contenido'] = self::pintar($nombre, $datos);
        return Respuesta::html(self::pintar('plantilla', $datos), $estado);
    }

    /** @param array<string, mixed> $datos */
    private static function pintar(string $nombre, array $datos): string
    {
        $e = static fn (mixed $texto): string => htmlspecialchars(
            is_scalar($texto) ? (string) $texto : '',
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
        extract($datos, EXTR_SKIP);
        ob_start();
        require dirname(__DIR__, 2) . "/vistas/$nombre.php";
        return (string) ob_get_clean();
    }
}
