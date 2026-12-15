<?php

declare(strict_types=1);

namespace Receso\Repositorios;

use Receso\Nucleo\BaseDatos;

final class DireccionRepositorio
{
    public function __construct(private readonly BaseDatos $bd)
    {
    }

    /** @return list<array<string, mixed>> */
    public function delUsuario(int $usuarioId): array
    {
        return $this->bd->filas(
            'SELECT id, alias, detalle, lat, lng FROM direcciones WHERE usuario_id = ? ORDER BY id',
            [$usuarioId]
        );
    }

    /** @return array<string, mixed>|null Solo si la direccion es de ese usuario */
    public function buscar(int $id, int $usuarioId): ?array
    {
        return $this->bd->fila(
            'SELECT id, alias, detalle, lat, lng FROM direcciones WHERE id = ? AND usuario_id = ?',
            [$id, $usuarioId]
        );
    }

    public function crear(int $usuarioId, string $alias, string $detalle, float $lat, float $lng): int
    {
        return $this->bd->insertar(
            'INSERT INTO direcciones (usuario_id, alias, detalle, lat, lng) VALUES (?, ?, ?, ?, ?)',
            [$usuarioId, $alias, $detalle, $lat, $lng]
        );
    }
}
