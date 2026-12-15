<?php

declare(strict_types=1);

namespace Receso\Repositorios;

use Receso\Dominio\EstadoPedido;
use Receso\Dominio\Rol;
use Receso\Nucleo\BaseDatos;
use Receso\Nucleo\Identidad;

final class PedidoRepositorio
{
    private const ACTIVOS = '"PENDIENTE_PAGO","PAGO_FALLIDO","PAGADO","ACEPTADO","EN_PREPARACION","LISTO","EN_CAMINO"';

    /** Los nombres salen con JOIN; la tabla pedidos solo guarda los id. */
    private const CONSULTA = 'SELECT p.*, TIMESTAMPDIFF(MINUTE, NOW(), p.timbre_en) AS minutos_timbre,
            c.nombre AS cliente, c.telefono AS cliente_telefono,
            r.nombre AS restaurante, r.dueno_id, r.ubicacion, r.lat AS r_lat, r.lng AS r_lng, r.minutos_cocina,
            d.alias, d.detalle, d.lat AS d_lat, d.lng AS d_lng,
            m.nombre AS repartidor, m.telefono AS repartidor_telefono, q.codigo AS cupon, k.puntos_restaurante
        FROM pedidos p
        INNER JOIN usuarios c ON c.id = p.cliente_id
        INNER JOIN restaurantes r ON r.id = p.restaurante_id
        INNER JOIN direcciones d ON d.id = p.direccion_id
        LEFT JOIN usuarios m ON m.id = p.repartidor_id
        LEFT JOIN cupones q ON q.id = p.cupon_id
        LEFT JOIN calificaciones k ON k.pedido_id = p.id';

    public function __construct(private readonly BaseDatos $bd)
    {
    }

    /** @param array<string, mixed> $d */
    public function crear(array $d): int
    {
        return $this->bd->insertar(
            'INSERT INTO pedidos (cliente_id, restaurante_id, direccion_id, cupon_id, subtotal, envio, descuento,
                                  notas, timbre_en, pin_entrega)
             VALUES (:cliente_id, :restaurante_id, :direccion_id, :cupon_id, :subtotal, :envio, :descuento,
                     :notas, NOW() + INTERVAL :timbre MINUTE, :pin)',
            $d
        );
    }

    public function agregarDetalle(int $pedidoId, int $productoId, int $cantidad, string $precio): void
    {
        $this->bd->ejecutar(
            'INSERT INTO pedidos_detalle (pedido_id, producto_id, cantidad, precio_unitario) VALUES (?, ?, ?, ?)',
            [$pedidoId, $productoId, $cantidad, $precio]
        );
    }

    /** @return array<string, mixed>|null */
    public function buscar(int $id): ?array
    {
        return $this->bd->fila(self::CONSULTA . ' WHERE p.id = ?', [$id]);
    }

    /**
     * Igual que buscar, pero nadie mas puede cambiarlo hasta que termine la transaccion.
     *
     * @return array<string, mixed>|null
     */
    public function bloquear(int $id): ?array
    {
        return $this->bd->valor('SELECT id FROM pedidos WHERE id = ? FOR UPDATE', [$id]) ? $this->buscar($id) : null;
    }

    public function cambiarEstado(int $id, EstadoPedido $de, EstadoPedido $a, ?int $usuarioId): void
    {
        $this->bd->ejecutar('UPDATE pedidos SET estado = ? WHERE id = ?', [$a->value, $id]);
        $this->anotar($id, $de, $a, $usuarioId);
    }

    public function anotar(int $id, ?EstadoPedido $de, EstadoPedido $a, ?int $usuarioId): void
    {
        $this->bd->ejecutar(
            'INSERT INTO pedidos_historial (pedido_id, usuario_id, de_estado, a_estado) VALUES (?, ?, ?, ?)',
            [$id, $usuarioId, $de?->value, $a->value]
        );
    }

    /**
     * Una sola sentencia decide quien se queda con el pedido. Si dos
     * repartidores lo tocan a la vez, solo a uno le cambia la fila.
     */
    public function tomar(int $id, int $repartidorId): bool
    {
        return $this->bd->ejecutar(
            'UPDATE pedidos SET repartidor_id = ? WHERE id = ? AND repartidor_id IS NULL AND estado = "LISTO"',
            [$repartidorId, $id]
        )->rowCount() === 1;
    }

    public function llevaOtro(int $repartidorId): bool
    {
        return (bool) $this->bd->valor(
            'SELECT 1 FROM pedidos WHERE repartidor_id = ? AND estado = "EN_CAMINO"',
            [$repartidorId]
        );
    }

    public function sumarIntento(int $id): void
    {
        $this->bd->ejecutar('UPDATE pedidos SET intentos_pin = intentos_pin + 1 WHERE id = ?', [$id]);
    }

    public function guardarUbicacion(int $id, float $lat, float $lng): void
    {
        $this->bd->ejecutar('INSERT INTO ubicaciones_repartidor (pedido_id, lat, lng) VALUES (?, ?, ?)', [$id, $lat, $lng]);
    }

    /** @return array<string, mixed>|null */
    public function ultimaUbicacion(int $id): ?array
    {
        return $this->bd->fila(
            'SELECT lat, lng, creado_en FROM ubicaciones_repartidor WHERE pedido_id = ? ORDER BY id DESC LIMIT 1',
            [$id]
        );
    }

    /** @return list<array<string, mixed>> */
    public function historial(int $id): array
    {
        return $this->bd->filas(
            'SELECT h.de_estado, h.a_estado, h.creado_en, u.nombre AS quien, u.rol
             FROM pedidos_historial h LEFT JOIN usuarios u ON u.id = h.usuario_id
             WHERE h.pedido_id = ? ORDER BY h.id',
            [$id]
        );
    }

    /**
     * El detalle de varios pedidos con una sola consulta.
     *
     * @param list<int> $ids
     * @return array<int, list<array<string, mixed>>>
     */
    public function detalles(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $signos = implode(',', array_fill(0, count($ids), '?'));
        $agrupado = [];
        foreach (
            $this->bd->filas(
                "SELECT t.pedido_id, t.producto_id, t.cantidad, t.precio_unitario, p.nombre, p.imagen
                 FROM pedidos_detalle t INNER JOIN productos p ON p.id = t.producto_id
                 WHERE t.pedido_id IN ($signos) ORDER BY t.id",
                $ids
            ) as $fila
        ) {
            $agrupado[(int) $fila['pedido_id']][] = $fila;
        }
        return $agrupado;
    }

    /**
     * Cada rol ve solo lo suyo.
     *
     * @param array{pagina: int, por_pagina: int} $p
     * @return array{list<array<string, mixed>>, int}
     */
    public function listar(Identidad $quien, string $estado, array $p): array
    {
        [$donde, $valores] = match ($quien->rol) {
            Rol::Cliente => ['p.cliente_id = ?', [$quien->id]],
            Rol::Restaurante => [
                'r.dueno_id = ? AND p.estado NOT IN ("PENDIENTE_PAGO","PAGO_FALLIDO","CANCELADO")', [$quien->id],
            ],
            Rol::Repartidor => ['p.repartidor_id = ?', [$quien->id]],
            Rol::Admin => ['1 = 1', []],
        };
        if ($estado === 'activos') {
            $donde .= ' AND p.estado IN (' . self::ACTIVOS . ')';
        } elseif ($estado === 'terminados') {
            $donde .= ' AND p.estado NOT IN (' . self::ACTIVOS . ')';
        } elseif ($estado !== '') {
            $donde .= ' AND p.estado = ?';
            $valores[] = $estado;
        }
        $total = 'SELECT COUNT(*) FROM pedidos p INNER JOIN restaurantes r ON r.id = p.restaurante_id WHERE ';
        return [
            $this->bd->filas(
                self::CONSULTA . " WHERE $donde ORDER BY p.id DESC LIMIT ? OFFSET ?",
                [...$valores, $p['por_pagina'], ($p['pagina'] - 1) * $p['por_pagina']]
            ),
            (int) $this->bd->valor($total . $donde, $valores),
        ];
    }

    /** @return list<array<string, mixed>> Listos y sin repartidor; primero el timbre mas cercano */
    public function disponibles(): array
    {
        return $this->bd->filas(
            self::CONSULTA . ' WHERE p.estado = "LISTO" AND p.repartidor_id IS NULL
             ORDER BY p.timbre_en IS NULL, p.timbre_en, p.id LIMIT 30'
        );
    }

    public function calificar(int $id, int $restaurante, int $repartidor, string $comentario): void
    {
        $this->bd->ejecutar(
            'INSERT INTO calificaciones (pedido_id, puntos_restaurante, puntos_repartidor, comentario) VALUES (?, ?, ?, ?)',
            [$id, $restaurante, $repartidor, $comentario]
        );
    }

    /** @return array<string, mixed> Numeros del panel del administrador */
    public function indicadores(): array
    {
        $cobrado = 'estado NOT IN ("PENDIENTE_PAGO","PAGO_FALLIDO","CANCELADO","RECHAZADO")';
        return [
            'hoy' => $this->bd->fila(
                "SELECT COUNT(*) AS pedidos, COALESCE(SUM(total), 0) AS ventas,
                        COALESCE(SUM(estado = 'ENTREGADO'), 0) AS entregados
                 FROM pedidos WHERE creado_en >= CURDATE() AND $cobrado"
            ),
            'activos' => (int) $this->bd->valor(
                'SELECT COUNT(*) FROM pedidos WHERE estado IN ("PAGADO","ACEPTADO","EN_PREPARACION","LISTO","EN_CAMINO")'
            ),
            'minutos_entrega' => $this->bd->valor(
                'SELECT ROUND(AVG(TIMESTAMPDIFF(SECOND, a.creado_en, b.creado_en)) / 60, 1)
                 FROM pedidos_historial a
                 INNER JOIN pedidos_historial b ON b.pedido_id = a.pedido_id AND b.a_estado = "ENTREGADO"
                 WHERE a.a_estado = "PAGADO" AND a.creado_en >= CURDATE()'
            ),
            'a_tiempo' => $this->bd->fila(
                'SELECT COUNT(*) AS total, COALESCE(SUM(h.creado_en <= p.timbre_en), 0) AS antes
                 FROM pedidos p INNER JOIN pedidos_historial h ON h.pedido_id = p.id AND h.a_estado = "ENTREGADO"
                 WHERE p.timbre_en IS NOT NULL AND p.creado_en >= CURDATE()'
            ),
            'por_estado' => $this->bd->filas(
                'SELECT estado, COUNT(*) AS cantidad FROM pedidos WHERE creado_en >= CURDATE() GROUP BY estado'
            ),
            'mas_pedidos' => $this->bd->filas(
                "SELECT pr.nombre, SUM(t.cantidad) AS cantidad
                 FROM pedidos_detalle t
                 INNER JOIN pedidos p ON p.id = t.pedido_id
                 INNER JOIN productos pr ON pr.id = t.producto_id
                 WHERE p.creado_en >= CURDATE() - INTERVAL 7 DAY AND p.$cobrado
                 GROUP BY pr.id, pr.nombre ORDER BY cantidad DESC, pr.nombre LIMIT 5"
            ),
            'por_restaurante' => $this->bd->filas(
                "SELECT r.nombre, COUNT(p.id) AS pedidos, COALESCE(SUM(p.total), 0) AS ventas
                 FROM restaurantes r
                 LEFT JOIN pedidos p ON p.restaurante_id = r.id AND p.creado_en >= CURDATE() AND p.$cobrado
                 WHERE r.activo = 1 GROUP BY r.id, r.nombre ORDER BY ventas DESC, r.nombre"
            ),
        ];
    }
}
