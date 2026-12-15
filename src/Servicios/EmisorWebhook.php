<?php

declare(strict_types=1);

namespace Receso\Servicios;

use Receso\Nucleo\Config;

/**
 * El lado del banco: arma el aviso, lo firma y lo envia. Lo usan el banco
 * simulado y la herramienta tools/simular_pago.php.
 */
final class EmisorWebhook
{
    public static function aviso(string $tipo, string $referencia, string $monto): string
    {
        return json_encode([
            'evento_id' => 'evt_' . bin2hex(random_bytes(12)),
            'tipo' => $tipo,
            'referencia' => $referencia,
            'monto' => $monto,
            'moneda' => 'PAB',
            'enviado_en' => date(DATE_ATOM),
        ], JSON_THROW_ON_ERROR);
    }

    public static function firma(string $cuerpo): string
    {
        return 'sha256=' . Banco::firmar($cuerpo);
    }

    /** Firma inventada por alguien que no conoce el secreto. */
    public static function firmaFalsa(): string
    {
        return 'sha256=' . bin2hex(random_bytes(32));
    }

    /** @return array{codigo: int, respuesta: string, ms: int} */
    public static function enviar(string $cuerpo, string $firma): array
    {
        $inicio = hrtime(true);
        $curl = curl_init(Config::texto('WEBHOOK_URL', 'http://127.0.0.1:8080/webhooks/pagos'));
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $cuerpo,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "X-Signature: $firma"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
        ]);
        $respuesta = curl_exec($curl);
        return [
            'codigo' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            'respuesta' => is_string($respuesta) ? $respuesta : curl_error($curl),
            'ms' => (int) ((hrtime(true) - $inicio) / 1_000_000),
        ];
    }
}
