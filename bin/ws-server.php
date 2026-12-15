<?php

/**
 * Servidor WebSocket. Es un proceso aparte que nunca termina: PHP normal
 * atiende una peticion y se apaga, asi que no puede avisarle nada a un
 * navegador despues.
 *
 * Uso: php bin/ws-server.php
 */

declare(strict_types=1);

use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;
use Ratchet\WebSocket\WsServer;
use React\EventLoop\Loop;
use React\Socket\SocketServer;
use Receso\Nucleo\Config;
use Receso\TiempoReal\ServidorWs;

require dirname(__DIR__) . '/vendor/autoload.php';

// Ratchet es de 2021 y PHP 8.4 marca parte de su codigo como "deprecated"
error_reporting(E_ALL & ~E_DEPRECATED);
date_default_timezone_set('America/Panama');
Config::cargar(dirname(__DIR__) . '/.env');

$bucle = Loop::get();
$direccion = Config::texto('WS_ESCUCHA', '127.0.0.1') . ':' . Config::entero('WS_PUERTO', 8081);
$servidor = new ServidorWs();

$ws = new WsServer($servidor);
$ws->enableKeepAlive($bucle, 30);
new IoServer(new HttpServer($ws), new SocketServer($direccion), $bucle);

// Cuatro veces por segundo busca avisos nuevos y los reparte
$bucle->addPeriodicTimer(0.25, $servidor->repartir(...));
$bucle->addPeriodicTimer(5, $servidor->limpiar(...));

echo date('H:i:s') . "  WebSocket de Receso escuchando en $direccion (Ctrl + C para apagar)\n";
$bucle->run();
