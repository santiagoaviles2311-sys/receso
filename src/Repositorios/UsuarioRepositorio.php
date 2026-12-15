<?php

declare(strict_types=1);

namespace Receso\Repositorios;

use Receso\Dominio\Rol;
use Receso\Nucleo\BaseDatos;

final class UsuarioRepositorio
{
    private const CAMPOS = 'id, nombre, correo, rol, telefono, activo, creado_en';

    public function __construct(private readonly BaseDatos $bd)
    {
    }

    /** @return array<string, mixed>|null */
    public function buscar(int $id): ?array
    {
        return $this->bd->fila('SELECT ' . self::CAMPOS . ' FROM usuarios WHERE id = ?', [$id]);
    }

    /**
     * Trae tambien el hash. Solo la usa el inicio de sesion.
     *
     * @return array<string, mixed>|null
     */
    public function porCorreo(string $correo): ?array
    {
        return $this->bd->fila('SELECT ' . self::CAMPOS . ', clave_hash FROM usuarios WHERE correo = ?', [$correo]);
    }

    public function correoOcupado(string $correo, int $menos = 0): bool
    {
        return (bool) $this->bd->valor('SELECT 1 FROM usuarios WHERE correo = ? AND id <> ?', [$correo, $menos]);
    }

    public function sigueActivo(int $id, Rol $rol): bool
    {
        return (bool) $this->bd->valor(
            'SELECT 1 FROM usuarios WHERE id = ? AND rol = ? AND activo = 1',
            [$id, $rol->value]
        );
    }

    /** @return array<string, mixed>|null */
    public function primeroConRol(Rol $rol): ?array
    {
        return $this->bd->fila(
            'SELECT ' . self::CAMPOS . ' FROM usuarios WHERE rol = ? AND activo = 1 ORDER BY id LIMIT 1',
            [$rol->value]
        );
    }

    public function crear(string $nombre, string $correo, string $hash, Rol $rol, ?string $telefono): int
    {
        return $this->bd->insertar(
            'INSERT INTO usuarios (nombre, correo, clave_hash, rol, telefono) VALUES (?, ?, ?, ?, ?)',
            [$nombre, $correo, $hash, $rol->value, $telefono]
        );
    }

    public function modificar(int $id, string $nombre, string $correo, string $rol, ?string $telefono, bool $activo): void
    {
        $this->bd->ejecutar(
            'UPDATE usuarios SET nombre = ?, correo = ?, rol = ?, telefono = ?, activo = ? WHERE id = ?',
            [$nombre, $correo, $rol, $telefono, (int) $activo, $id]
        );
    }

    public function cambiarClave(int $id, string $hash): void
    {
        $this->bd->ejecutar('UPDATE usuarios SET clave_hash = ? WHERE id = ?', [$hash, $id]);
    }

    /**
     * @param array{pagina: int, por_pagina: int} $p
     * @return array{list<array<string, mixed>>, int}
     */
    public function listar(string $rol, string $buscar, array $p): array
    {
        $donde = ' FROM usuarios WHERE (? = "" OR rol = ?) AND (nombre LIKE ? OR correo LIKE ?)';
        $valores = [$rol, $rol, "%$buscar%", "%$buscar%"];
        return [
            $this->bd->filas(
                'SELECT ' . self::CAMPOS . $donde . ' ORDER BY activo DESC, id DESC LIMIT ? OFFSET ?',
                [...$valores, $p['por_pagina'], ($p['pagina'] - 1) * $p['por_pagina']]
            ),
            (int) $this->bd->valor('SELECT COUNT(*)' . $donde, $valores),
        ];
    }

    public function guardarRefresh(int $usuarioId, string $hash, int $dias): void
    {
        $this->bd->ejecutar(
            'INSERT INTO refresh_tokens (usuario_id, token_hash, expira_en) VALUES (?, ?, NOW() + INTERVAL ? DAY)',
            [$usuarioId, $hash, $dias]
        );
    }

    /** @return array<string, mixed>|null */
    public function buscarRefresh(string $hash): ?array
    {
        return $this->bd->fila(
            'SELECT t.id, t.usuario_id, t.expira_en < NOW() AS vencido,
                    TIMESTAMPDIFF(SECOND, t.revocado_en, NOW()) AS revocado_hace
             FROM refresh_tokens t WHERE t.token_hash = ?',
            [$hash]
        );
    }

    public function revocarRefresh(int $id): void
    {
        $this->bd->ejecutar('UPDATE refresh_tokens SET revocado_en = NOW() WHERE id = ? AND revocado_en IS NULL', [$id]);
    }

    public function revocarTodos(int $usuarioId): void
    {
        $this->bd->ejecutar(
            'UPDATE refresh_tokens SET revocado_en = NOW() - INTERVAL 1 HOUR WHERE usuario_id = ? AND revocado_en IS NULL',
            [$usuarioId]
        );
    }
}
