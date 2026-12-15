<?php

/**
 * Espera a que un puerto responda. Lo usa iniciar.bat.
 *
 * Uso: php bin/esperar.php <puerto> <segundos>
 */

declare(strict_types=1);

$hasta = microtime(true) + (int) ($argv[2] ?? 10);
do {
    $conexion = @fsockopen('127.0.0.1', (int) ($argv[1] ?? 0), timeout: 1);
    if ($conexion) {
        fclose($conexion);
        exit(0);
    }
    usleep(300_000);
} while (microtime(true) < $hasta);
exit(1);
