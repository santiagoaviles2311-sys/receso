<?php

/**
 * Front controller: toda peticion entra por aqui.
 * router -> middleware -> controlador -> servicio -> repositorio
 */

declare(strict_types=1);

use Receso\Aplicacion;
use Receso\Nucleo\Config;
use Receso\Nucleo\Peticion;

require dirname(__DIR__) . '/vendor/autoload.php';

date_default_timezone_set('America/Panama');
ini_set('display_errors', '0');
Config::cargar(dirname(__DIR__) . '/.env');

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');
// Solo corre JavaScript que venga de nuestro propio servidor: segunda barrera contra XSS
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https://tile.openstreetmap.org; "
    . "connect-src 'self' ws: wss:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header_remove('X-Powered-By');

(new Aplicacion())->atender(Peticion::delServidor())->enviar();
