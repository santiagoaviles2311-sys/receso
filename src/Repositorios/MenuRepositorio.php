<?php

declare(strict_types=1);

namespace Receso\Repositorios;

use Receso\Nucleo\BaseDatos;

/** Categorias y productos de una cafeteria. */
final class MenuRepositorio
{
    public function __construct(private readonly BaseDatos $bd)
    {
    }

    /** @return list<array<string, mixed>> Una fila por producto, con su categoria */
    public function menu(int $restauranteId): array
    {
        return $this->bd->filas(
            'SELECT c.id AS categoria_id, c.nombre AS categoria, p.id, p.nombre, p.descripcion, p.precio,
                    p.imagen, p.disponible
             FROM categorias c
             LEFT JOIN productos p ON p.categoria_id = c.id AND p.activo = 1
             WHERE c.restaurante_id = ?
             ORDER BY c.orden, c.id, p.id',
            [$restauranteId]
        );
    }

    /**
     * Trae los productos pedidos, pero solo si son de ese restaurante.
     *
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> Con el id del producto como clave
     */
    public function productosDe(int $restauranteId, array $ids): array
    {
        $signos = implode(',', array_fill(0, count($ids), '?'));
        $filas = $this->bd->filas(
            "SELECT p.id, p.nombre, p.precio, p.disponible
             FROM productos p INNER JOIN categorias c ON c.id = p.categoria_id
             WHERE c.restaurante_id = ? AND p.activo = 1 AND p.id IN ($signos)",
            [$restauranteId, ...$ids]
        );
        return array_column($filas, null, 'id');
    }

    /** @return array<string, mixed>|null */
    public function producto(int $id): ?array
    {
        return $this->bd->fila(
            'SELECT p.id, p.categoria_id, p.nombre, p.descripcion, p.precio, p.imagen, p.disponible, c.restaurante_id
             FROM productos p INNER JOIN categorias c ON c.id = p.categoria_id
             WHERE p.id = ? AND p.activo = 1',
            [$id]
        );
    }

    public function duenoDeCategoria(int $categoriaId): ?int
    {
        $id = $this->bd->valor('SELECT restaurante_id FROM categorias WHERE id = ?', [$categoriaId]);
        return $id === null ? null : (int) $id;
    }

    public function categoriaRepetida(int $restauranteId, string $nombre): bool
    {
        return (bool) $this->bd->valor(
            'SELECT 1 FROM categorias WHERE restaurante_id = ? AND nombre = ?',
            [$restauranteId, $nombre]
        );
    }

    public function crearCategoria(int $restauranteId, string $nombre): int
    {
        return $this->bd->insertar(
            'INSERT INTO categorias (restaurante_id, nombre, orden)
             SELECT ?, ?, COALESCE(MAX(orden), 0) + 1 FROM categorias WHERE restaurante_id = ?',
            [$restauranteId, $nombre, $restauranteId]
        );
    }

    public function crearProducto(int $categoriaId, string $nombre, string $descripcion, float $precio): int
    {
        return $this->bd->insertar(
            'INSERT INTO productos (categoria_id, nombre, descripcion, precio) VALUES (?, ?, ?, ?)',
            [$categoriaId, $nombre, $descripcion, $precio]
        );
    }

    /** @param array<string, mixed> $d */
    public function modificarProducto(int $id, array $d): void
    {
        $this->bd->ejecutar(
            'UPDATE productos SET categoria_id = :categoria_id, nombre = :nombre, descripcion = :descripcion,
                precio = :precio, disponible = :disponible WHERE id = :id',
            $d + ['id' => $id]
        );
    }

    /** No se borra la fila: los pedidos viejos todavia la necesitan. */
    public function quitarProducto(int $id): void
    {
        $this->bd->ejecutar('UPDATE productos SET activo = 0 WHERE id = ?', [$id]);
    }
}
