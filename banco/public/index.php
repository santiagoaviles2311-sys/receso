<?php

/**
 * BANCO DE PRUEBA
 * Es un sistema aparte de Receso: tiene su propio servidor (puerto 8090), su
 * propia base de datos (SQLite) y solo comparte un secreto. Cuando el cliente
 * decide, el banco le avisa a Receso con un webhook firmado.
 *
 *   /          pagina de pago
 *   /consola   avisos enviados, con botones para reenviar y falsificar (solo en modo demo)
 */

declare(strict_types=1);

use Receso\Nucleo\Config;
use Receso\Servicios\Banco;
use Receso\Servicios\EmisorWebhook;

$raiz = dirname(__DIR__, 2);
require "$raiz/vendor/autoload.php";
date_default_timezone_set('America/Panama');
ini_set('display_errors', '0');
Config::cargar("$raiz/.env");

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");

$bd = new PDO("sqlite:$raiz/banco/datos/banco.sqlite", options: [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$bd->exec('CREATE TABLE IF NOT EXISTS pagos (referencia TEXT PRIMARY KEY, estado TEXT NOT NULL)');
$bd->exec('CREATE TABLE IF NOT EXISTS avisos (
    id INTEGER PRIMARY KEY, nota TEXT, cuerpo TEXT, codigo INTEGER, respuesta TEXT, ms INTEGER, hora TEXT)');

$e = static fn (mixed $t): string => htmlspecialchars((string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$leer = static fn (array $de, string $campo): string => is_string($de[$campo] ?? null) ? $de[$campo] : '';

$avisar = static function (string $cuerpo, string $firma, string $nota) use ($bd): array {
    $r = EmisorWebhook::enviar($cuerpo, $firma);
    $bd->prepare('INSERT INTO avisos (nota, cuerpo, codigo, respuesta, ms, hora) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$nota, $cuerpo, $r['codigo'], $r['respuesta'], $r['ms'], date('H:i:s')]);
    return $r;
};
$mostrar = static function (string $vista, array $datos = [], int $codigoHttp = 200) use ($e): never {
    http_response_code($codigoHttp);
    header('Content-Type: text/html; charset=utf-8');
    extract($datos, EXTR_SKIP);
    require dirname(__DIR__) . '/vistas.php';
    exit;
};

$ruta = trim((string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
$envia = $_SERVER['REQUEST_METHOD'] === 'POST';

// ------------------------------------------------------------- consola
if ($ruta === 'consola') {
    if (!Config::si('APP_DEMO')) {
        $mostrar('error', ['mensaje' => 'La consola solo existe en modo demo.'], 404);
    }
    if ($envia) {
        $fila = $bd->prepare('SELECT cuerpo FROM avisos WHERE id = ?');
        $fila->execute([(int) $leer($_POST, 'id')]);
        if ($cuerpo = $fila->fetchColumn()) {
            $leer($_POST, 'accion') === 'falsa'
                ? $avisar(EmisorWebhook::aviso('pago.aprobado', 'REC-FALSA', '0.01'), EmisorWebhook::firmaFalsa(), 'Firma falsa')
                : $avisar((string) $cuerpo, EmisorWebhook::firma((string) $cuerpo), 'Reenviado');
        }
        header('Location: consola', true, 303);
        exit;
    }
    $ultimos = $bd->prepare('SELECT * FROM avisos ORDER BY id DESC LIMIT 30');
    $ultimos->execute();
    $mostrar('consola', ['avisos' => $ultimos->fetchAll()]);
}
if ($ruta !== '') {
    $mostrar('error', ['mensaje' => 'Esa página no existe.'], 404);
}

// ------------------------------------------------------- pagina de pago
$origen = $envia ? $_POST : $_GET;
$pago = ['ref' => $leer($origen, 'ref'), 'monto' => $leer($origen, 'monto'), 'volver' => $leer($origen, 'volver')];
$firma = $leer($origen, 'firma');

// El enlace viene firmado por Receso: si alguien cambia el monto, no abre
if (!hash_equals(Banco::firmar(implode('|', $pago)), $firma)) {
    $mostrar('error', ['mensaje' => 'Este enlace de pago no es válido o fue modificado.'], 400);
}
$anterior = $bd->prepare('SELECT estado FROM pagos WHERE referencia = ?');
$anterior->execute([$pago['ref']]);
$estado = $anterior->fetchColumn() ?: null;

if (!$envia || $estado !== null) {
    $mostrar('pago', ['pago' => $pago, 'firma' => $firma, 'estado' => $estado]);
}

$aprobado = $leer($_POST, 'decision') === 'aprobar';
$cuerpo = EmisorWebhook::aviso($aprobado ? 'pago.aprobado' : 'pago.rechazado', $pago['ref'], $pago['monto']);

// Si Receso no responde, el banco insiste hasta 3 veces con el mismo evento
for ($intento = 1; $intento <= 3; $intento++) {
    $r = $avisar($cuerpo, EmisorWebhook::firma($cuerpo), $intento === 1 ? 'Enviado' : "Intento $intento");
    if ($r['codigo'] >= 200 && $r['codigo'] < 500) {
        break;
    }
    usleep(400_000);
}
$bd->prepare('INSERT OR IGNORE INTO pagos (referencia, estado) VALUES (?, ?)')
    ->execute([$pago['ref'], $aprobado ? 'aprobado' : 'rechazado']);
header('Location: ' . $pago['volver'], true, 303);
