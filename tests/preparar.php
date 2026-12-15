<?php

/**
 * Arranque de las pruebas: crea una base de datos aparte (receso_pruebas) con
 * las mismas tablas y datos. Nunca toca la base "receso" de la demo.
 */

declare(strict_types=1);

use Receso\Nucleo\BaseDatos;
use Receso\Nucleo\Config;

$raiz = dirname(__DIR__);
require "$raiz/vendor/autoload.php";

date_default_timezone_set('America/Panama');
Config::cargar(is_file("$raiz/.env") ? "$raiz/.env" : "$raiz/.env.example");
Config::poner('DB_NOMBRE', 'receso_pruebas');
Config::poner('JWT_SECRETO', 'secreto-solo-para-pruebas');
Config::poner('BANCO_SECRETO', 'banco-solo-para-pruebas');
Config::poner('APP_DEMO', 'true');

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d', Config::texto('DB_SERVIDOR', '127.0.0.1'), Config::entero('DB_PUERTO', 3306)),
    Config::texto('DB_USUARIO', 'root'),
    Config::texto('DB_CLAVE'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdo->exec('CREATE DATABASE IF NOT EXISTS receso_pruebas CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci');

$bd = new BaseDatos('receso_pruebas');
$bd->correrArchivo("$raiz/database/schema.sql");
$bd->correrArchivo("$raiz/database/seed.sql");
