<?php

/**
 * Simulador de la pasarela de pagos: firma y envia el webhook.
 *
 *   php tools/simular_pago.php aprobar        aprueba el ultimo pago pendiente
 *   php tools/simular_pago.php rechazar       lo rechaza
 *   php tools/simular_pago.php duplicar       envia dos veces el mismo evento
 *   php tools/simular_pago.php firma-falsa    envia una firma inventada
 *
 * Para un pedido concreto agrega su numero:  ... aprobar 14
 */

declare(strict_types=1);

use Receso\Nucleo\BaseDatos;
use Receso\Nucleo\Config;
use Receso\Servicios\EmisorWebhook;

require dirname(__DIR__) . '/vendor/autoload.php';
date_default_timezone_set('America/Panama');
Config::cargar(dirname(__DIR__) . '/.env');

$accion = $argv[1] ?? '';
if (!in_array($accion, ['aprobar', 'rechazar', 'duplicar', 'firma-falsa'], true)) {
    exit("Uso: php tools/simular_pago.php aprobar|rechazar|duplicar|firma-falsa [pedido]\n");
}
$pedido = (int) ($argv[2] ?? 0);
$pago = (new BaseDatos())->fila(
    'SELECT pedido_id, referencia, monto FROM pagos
     WHERE estado = "pendiente" AND (? = 0 OR pedido_id = ?) ORDER BY id DESC LIMIT 1',
    [$pedido, $pedido]
);
if (!$pago) {
    exit("No hay pagos pendientes. Crea un pedido y no lo pagues todavia.\n");
}

$tipo = $accion === 'rechazar' ? 'pago.rechazado' : 'pago.aprobado';
$cuerpo = EmisorWebhook::aviso($tipo, (string) $pago['referencia'], (string) $pago['monto']);
$firma = $accion === 'firma-falsa' ? EmisorWebhook::firmaFalsa() : EmisorWebhook::firma($cuerpo);

echo "Pedido #{$pago['pedido_id']}, B/. {$pago['monto']}\n$cuerpo\nX-Signature: $firma\n\n";
foreach (range(1, $accion === 'duplicar' ? 2 : 1) as $vez) {
    $r = EmisorWebhook::enviar($cuerpo, $firma);
    echo "Envio $vez -> HTTP {$r['codigo']} en {$r['ms']} ms  {$r['respuesta']}\n";
}
