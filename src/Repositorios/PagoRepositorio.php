<?php

declare(strict_types=1);

namespace Receso\Repositorios;

use Receso\Nucleo\BaseDatos;

/** Pagos y bitacora de los webhooks. */
final class PagoRepositorio
{
    public function __construct(private readonly BaseDatos $bd)
    {
    }

    public function crear(int $pedidoId, string $referencia, string $monto): int
    {
        return $this->bd->insertar(
            'INSERT INTO pagos (pedido_id, referencia, monto) VALUES (?, ?, ?)',
            [$pedidoId, $referencia, $monto]
        );
    }

    /** @return array<string, mixed>|null */
    public function ultimo(int $pedidoId): ?array
    {
        return $this->bd->fila(
            'SELECT id, referencia, monto, estado FROM pagos WHERE pedido_id = ? ORDER BY id DESC LIMIT 1',
            [$pedidoId]
        );
    }

    /** @return array<string, mixed>|null */
    public function bloquearPorReferencia(string $referencia): ?array
    {
        return $this->bd->fila(
            'SELECT id, pedido_id, monto, estado FROM pagos WHERE referencia = ? FOR UPDATE',
            [$referencia]
        );
    }

    public function marcar(int $id, string $estado): void
    {
        $this->bd->ejecutar('UPDATE pagos SET estado = ?, actualizado_en = NOW() WHERE id = ?', [$estado, $id]);
    }

    public function reembolsar(int $pedidoId): void
    {
        $this->bd->ejecutar(
            'UPDATE pagos SET estado = "reembolsado", actualizado_en = NOW() WHERE pedido_id = ? AND estado = "aprobado"',
            [$pedidoId]
        );
    }

    public function eventoYaProcesado(string $eventoId): bool
    {
        return (bool) $this->bd->valor('SELECT 1 FROM webhook_eventos WHERE evento_id = ?', [$eventoId]);
    }

    /** @param array<string, mixed> $d */
    public function anotarEvento(array $d): int
    {
        return $this->bd->insertar(
            'INSERT INTO webhook_eventos (pago_id, evento_id, tipo, cuerpo, ip, firma_valida, resultado, codigo_http)
             VALUES (:pago_id, :evento_id, :tipo, :cuerpo, :ip, :firma_valida, :resultado, :codigo_http)',
            $d
        );
    }

    /**
     * @param array{pagina: int, por_pagina: int} $p
     * @return array{list<array<string, mixed>>, int}
     */
    public function bitacora(string $resultado, array $p): array
    {
        $donde = ' FROM webhook_eventos w LEFT JOIN pagos g ON g.id = w.pago_id WHERE (? = "" OR w.resultado = ?)';
        return [
            $this->bd->filas(
                'SELECT w.id, w.evento_id, w.tipo, w.cuerpo, w.ip, w.firma_valida, w.resultado, w.codigo_http,
                        w.recibido_en, g.pedido_id' . $donde . ' ORDER BY w.id DESC LIMIT ? OFFSET ?',
                [$resultado, $resultado, $p['por_pagina'], ($p['pagina'] - 1) * $p['por_pagina']]
            ),
            (int) $this->bd->valor('SELECT COUNT(*)' . $donde, [$resultado, $resultado]),
        ];
    }
}
