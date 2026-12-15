<?php

declare(strict_types=1);

namespace Receso\TiempoReal;

use Receso\Dominio\Rol;
use Receso\Nucleo\Identidad;
use Receso\Repositorios\PedidoRepositorio;
use Receso\Repositorios\RestauranteRepositorio;

/** Decide quien puede escuchar cada canal del WebSocket. */
final class Permisos
{
    public function __construct(
        private readonly PedidoRepositorio $pedidos,
        private readonly RestauranteRepositorio $restaurantes,
    ) {
    }

    public function puedeEscuchar(Identidad $quien, string $canal): bool
    {
        if ($canal === 'admin') {
            return $quien->rol === Rol::Admin;
        }
        if ($canal === 'repartidores') {
            return in_array($quien->rol, [Rol::Repartidor, Rol::Admin], true);
        }
        if (!preg_match('/^(pedido|restaurante)\.(\d{1,9})$/', $canal, $partes)) {
            return false;
        }
        if ($quien->rol === Rol::Admin) {
            return true;
        }
        $id = (int) $partes[2];
        if ($partes[1] === 'restaurante') {
            return $quien->rol === Rol::Restaurante && $this->restaurantes->esDueno($id, $quien->id);
        }
        $pedido = $this->pedidos->buscar($id);
        return $pedido !== null && self::participa($pedido, $quien);
    }

    /**
     * El cliente que lo pidio, la cafeteria que lo prepara, el repartidor que
     * lo lleva y el administrador. Nadie mas.
     *
     * @param array<string, mixed> $pedido
     */
    public static function participa(array $pedido, Identidad $quien): bool
    {
        return match ($quien->rol) {
            Rol::Cliente => (int) $pedido['cliente_id'] === $quien->id,
            Rol::Restaurante => (int) $pedido['dueno_id'] === $quien->id,
            Rol::Repartidor => (int) $pedido['repartidor_id'] === $quien->id,
            Rol::Admin => true,
        };
    }
}
