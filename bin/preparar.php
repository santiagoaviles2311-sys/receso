<?php

/**
 * Deja Receso listo para usar (o para volver a empezar la demo):
 *   1. crea el archivo .env con secretos al azar, si no existe
 *   2. crea la base de datos, las tablas y los datos de prueba
 *
 * Uso: php bin/preparar.php           borra todo y vuelve a cargar los datos de prueba
 *      php bin/preparar.php si-falta  no toca nada si ya esta instalado
 */

declare(strict_types=1);

use Receso\Nucleo\BaseDatos;
use Receso\Nucleo\Config;

$raiz = dirname(__DIR__);
require "$raiz/vendor/autoload.php";

if (!is_file("$raiz/.env")) {
    $plantilla = (string) file_get_contents("$raiz/.env.example");
    foreach (['JWT_SECRETO', 'BANCO_SECRETO'] as $clave) {
        $plantilla = str_replace("$clave=\"cambiar\"", "$clave=\"" . bin2hex(random_bytes(32)) . '"', $plantilla);
    }
    file_put_contents("$raiz/.env", $plantilla);
    echo "Creado .env con secretos nuevos\n";
}
Config::cargar("$raiz/.env");

$soloSiFalta = ($argv[1] ?? '') === 'si-falta';
$nombre = $soloSiFalta ? Config::texto('DB_NOMBRE', 'receso') : $argv[1] ?? Config::texto('DB_NOMBRE', 'receso');
if (!preg_match('/^receso\w*$/', $nombre)) {
    exit("Por seguridad, la base de datos debe llamarse receso...\n");
}
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d', Config::texto('DB_SERVIDOR', '127.0.0.1'), Config::entero('DB_PUERTO', 3306)),
    Config::texto('DB_USUARIO', 'root'),
    Config::texto('DB_CLAVE'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `$nombre` CHARACTER SET utf8mb4 COLLATE utf8mb4_spanish_ci");

$bd = new BaseDatos($nombre);
if ($soloSiFalta && $bd->valor("SHOW TABLES LIKE 'limites_api'")) {
    exit("La base de datos ya estaba lista\n");
}
$bd->correrArchivo("$raiz/database/schema.sql");
$bd->correrArchivo("$raiz/database/seed.sql");
@unlink("$raiz/banco/datos/banco.sqlite");

$tablas = (int) $bd->valor('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ?', [$nombre]);
printf(
    "Base de datos \"%s\" lista: %d tablas, %d usuarios, %d productos, %d pedidos\n",
    $nombre,
    $tablas,
    $bd->valor('SELECT COUNT(*) FROM usuarios'),
    $bd->valor('SELECT COUNT(*) FROM productos'),
    $bd->valor('SELECT COUNT(*) FROM pedidos')
);
