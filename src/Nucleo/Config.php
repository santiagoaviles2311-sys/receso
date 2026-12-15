<?php

declare(strict_types=1);

namespace Receso\Nucleo;

/**
 * Lee la configuracion del archivo .env. Las variables de entorno del
 * sistema mandan sobre el archivo (asi la usa Docker).
 */
final class Config
{
    /** @var array<string, string> */
    private static array $datos = [];

    public static function cargar(string $archivo): void
    {
        // Los comentarios van con # porque Docker lee este mismo archivo, pero PHP solo entiende ;
        $texto = is_file($archivo) ? preg_replace('/^\s*#.*$/m', '', (string) file_get_contents($archivo)) : '';
        $leido = parse_ini_string((string) $texto, false, INI_SCANNER_RAW);
        self::$datos = array_map(strval(...), $leido ?: []);
    }

    /** Solo para las pruebas. */
    public static function poner(string $clave, string $valor): void
    {
        self::$datos[$clave] = $valor;
    }

    public static function texto(string $clave, string $porDefecto = ''): string
    {
        $entorno = getenv($clave);
        return $entorno !== false ? $entorno : (self::$datos[$clave] ?? $porDefecto);
    }

    public static function entero(string $clave, int $porDefecto): int
    {
        $valor = self::texto($clave);
        return is_numeric($valor) ? (int) $valor : $porDefecto;
    }

    public static function si(string $clave): bool
    {
        return in_array(strtolower(self::texto($clave)), ['true', '1', 'si', 'on'], true);
    }
}
