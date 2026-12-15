<?php

declare(strict_types=1);

namespace Receso\Repositorios;

use Receso\Nucleo\BaseDatos;

final class RestauranteRepositorio
{
    private const CAMPOS = 'r.id, r.dueno_id, r.nombre, r.descripcion, r.ubicacion, r.lat, r.lng, r.imagen,
        r.minutos_cocina, r.abierto, r.activo';

    public function __construct(private readonly BaseDatos $bd)
    {
    }

    /** @return array<string, mixed>|null */
    public function buscar(int $id): ?array
    {
        return $this->bd->fila('SELECT ' . self::CAMPOS . ' FROM restaurantes r WHERE r.id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function delDueno(int $usuarioId): ?array
    {
        return $this->bd->fila(
            'SELECT ' . self::CAMPOS . ' FROM restaurantes r WHERE r.dueno_id = ? AND r.activo = 1 ORDER BY r.id LIMIT 1',
            [$usuarioId]
        );
    }

    public function esDueno(int $restauranteId, int $usuarioId): bool
    {
        return (bool) $this->bd->valor(
            'SELECT 1 FROM restaurantes WHERE id = ? AND dueno_id = ?',
            [$restauranteId, $usuarioId]
        );
    }

    /**
     * Lista publica, con su calificacion promedio.
     *
     * @param array{pagina: int, por_pagina: int} $p
     * @return array{list<array<string, mixed>>, int}
     */
    public function listar(string $buscar, bool $conInactivos, array $p): array
    {
        $donde = ' FROM restaurantes r WHERE (r.activo = 1 OR ? = 1) AND (r.nombre LIKE ? OR r.descripcion LIKE ?
            OR EXISTS (SELECT 1 FROM productos pr INNER JOIN categorias c ON c.id = pr.categoria_id
                       WHERE c.restaurante_id = r.id AND pr.activo = 1 AND pr.nombre LIKE ?))';
        $valores = [(int) $conInactivos, "%$buscar%", "%$buscar%", "%$buscar%"];
        return [
            $this->bd->filas(
                'SELECT ' . self::CAMPOS . ',
                    (SELECT ROUND(AVG(k.puntos_restaurante), 1) FROM calificaciones k
                     INNER JOIN pedidos p ON p.id = k.pedido_id WHERE p.restaurante_id = r.id) AS puntos,
                    (SELECT COUNT(*) FROM calificaciones k
                     INNER JOIN pedidos p ON p.id = k.pedido_id WHERE p.restaurante_id = r.id) AS opiniones'
                . $donde . ' ORDER BY r.activo DESC, r.abierto DESC, r.id LIMIT ? OFFSET ?',
                [...$valores, $p['por_pagina'], ($p['pagina'] - 1) * $p['por_pagina']]
            ),
            (int) $this->bd->valor('SELECT COUNT(*)' . $donde, $valores),
        ];
    }

    /** @param array<string, mixed> $d */
    public function crear(array $d): int
    {
        return $this->bd->insertar(
            'INSERT INTO restaurantes (dueno_id, nombre, descripcion, ubicacion, lat, lng, minutos_cocina, abierto, activo)
             VALUES (:dueno_id, :nombre, :descripcion, :ubicacion, :lat, :lng, :minutos_cocina, :abierto, :activo)',
            $d
        );
    }

    /** @param array<string, mixed> $d */
    public function modificar(int $id, array $d): void
    {
        $this->bd->ejecutar(
            'UPDATE restaurantes SET dueno_id = :dueno_id, nombre = :nombre, descripcion = :descripcion,
                ubicacion = :ubicacion, lat = :lat, lng = :lng, minutos_cocina = :minutos_cocina,
                abierto = :abierto, activo = :activo WHERE id = :id',
            $d + ['id' => $id]
        );
    }

    public function abrir(int $id, bool $abierto): void
    {
        $this->bd->ejecutar('UPDATE restaurantes SET abierto = ? WHERE id = ?', [(int) $abierto, $id]);
    }

    public function desactivar(int $id): void
    {
        $this->bd->ejecutar('UPDATE restaurantes SET activo = 0, abierto = 0 WHERE id = ?', [$id]);
    }
}
