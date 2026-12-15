<?php

declare(strict_types=1);

namespace Receso\Servicios;

use PDOException;
use Receso\Dominio\Dinero;
use Receso\Dominio\EstadoPedido;
use Receso\Nucleo\BaseDatos;
use Receso\Repositorios\PagoRepositorio;
use Receso\TiempoReal\Publicador;

/**
 * Recibe los avisos del banco. Es el unico camino para que un pedido pase a
 * PAGADO: nunca se confia en lo que diga el navegador.
 */
final class PagoServicio
{
    private const TIPOS = ['pago.aprobado' => 'aprobado', 'pago.rechazado' => 'rechazado'];

    public function __construct(
        private readonly BaseDatos $bd,
        private readonly PagoRepositorio $pagos,
        private readonly PedidoServicio $pedidos,
        private readonly Publicador $publicador,
    ) {
    }

    /** @return array{codigo: int, resultado: string, mensaje: string} */
    public function recibir(string $cuerpo, string $firma, string $ip): array
    {
        $leido = json_decode($cuerpo, true);
        $leido = is_array($leido) ? $leido : [];
        $campo = fn (string $nombre): string => is_scalar($leido[$nombre] ?? null) ? (string) $leido[$nombre] : '';
        $evento = [
            'pago_id' => null,
            'evento_id' => null,
            'tipo' => mb_substr($campo('tipo'), 0, 40),
            'cuerpo' => mb_substr($cuerpo, 0, 4000),
            'ip' => $ip,
            'firma_valida' => 0,
        ];

        // 1. ¿De verdad lo mando el banco?
        if (!Banco::firmaCorrecta($cuerpo, $firma)) {
            return $this->cerrar($evento, 401, 'firma_invalida', 'La firma no coincide.');
        }
        $evento['firma_valida'] = 1;

        // 2. ¿Trae lo necesario?
        $id = $campo('evento_id');
        $estado = self::TIPOS[$campo('tipo')] ?? null;
        if (!preg_match('/^[\w-]{8,64}$/', $id) || $estado === null || $campo('referencia') === '') {
            return $this->cerrar($evento, 422, 'error', 'Faltan datos del evento.');
        }

        // 3. ¿Ya lo habiamos recibido? Entonces no se cobra dos veces
        if ($this->pagos->eventoYaProcesado($id)) {
            return $this->cerrar($evento, 200, 'duplicado', 'Este evento ya se había procesado.');
        }
        try {
            return $this->bd->transaccion(function () use ($evento, $id, $estado, $campo): array {
                $pago = $this->pagos->bloquearPorReferencia($campo('referencia'));
                if ($pago === null) {
                    return $this->cerrar($evento, 422, 'error', 'Esa referencia de pago no existe.');
                }
                $evento['pago_id'] = (int) $pago['id'];
                if (Dinero::centavos($campo('monto')) !== Dinero::centavos((string) $pago['monto'])) {
                    return $this->cerrar($evento, 422, 'error', 'El monto no coincide con el pedido.');
                }
                $evento['evento_id'] = $id;
                if ($pago['estado'] !== 'pendiente') {
                    return $this->cerrar($evento, 200, 'ignorado', 'Ese pago ya estaba resuelto.');
                }

                // 4. Evento nuevo y correcto: se guarda el pago y avanza el pedido
                $this->pagos->marcar((int) $pago['id'], $estado);
                $nuevo = $estado === 'aprobado' ? EstadoPedido::Pagado : EstadoPedido::PagoFallido;
                if (!$this->pedidos->aplicarPago((int) $pago['pedido_id'], $nuevo)) {
                    // El cliente cancelo mientras pagaba: se devuelve el dinero
                    $this->pagos->reembolsar((int) $pago['pedido_id']);
                }
                return $this->cerrar($evento, 200, 'procesado', "Pago $estado.");
            });
        } catch (PDOException $error) {
            // 1062: el mismo evento llego dos veces al mismo tiempo. La clave
            // unica de la base de datos dejo pasar solo al primero.
            if (($error->errorInfo[1] ?? 0) === 1062) {
                return $this->cerrar($evento, 200, 'duplicado', 'Este evento ya se había procesado.');
            }
            throw $error;
        }
    }

    /**
     * Todo lo que llega queda en la bitacora, tambien lo rechazado.
     *
     * @param array<string, mixed> $evento
     * @return array{codigo: int, resultado: string, mensaje: string}
     */
    private function cerrar(array $evento, int $codigo, string $resultado, string $mensaje): array
    {
        $this->pagos->anotarEvento($evento + ['resultado' => $resultado, 'codigo_http' => $codigo]);
        $this->publicador->publicar('admin', 'WebhookRecibido', ['resultado' => $resultado, 'codigo' => $codigo]);
        return ['codigo' => $codigo, 'resultado' => $resultado, 'mensaje' => $mensaje];
    }
}
