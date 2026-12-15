<?php

declare(strict_types=1);

namespace Receso\Nucleo;

use PDO;
use PDOStatement;
use Throwable;

/**
 * Conexion PDO y atajos para consultas preparadas. Es la unica clase que
 * ejecuta SQL, y siempre separa la consulta de los valores: asi se evita
 * la inyeccion SQL.
 */
final class BaseDatos
{
    private PDO $pdo;

    public function __construct(?string $nombre = null)
    {
        $this->pdo = new PDO(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                Config::texto('DB_SERVIDOR', '127.0.0.1'),
                Config::entero('DB_PUERTO', 3306),
                $nombre ?? Config::texto('DB_NOMBRE', 'receso')
            ),
            Config::texto('DB_USUARIO', 'root'),
            Config::texto('DB_CLAVE'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $this->pdo->exec("SET time_zone = '-05:00'");
    }

    /** @param array<int|string, mixed> $valores */
    public function ejecutar(string $sql, array $valores = []): PDOStatement
    {
        $sentencia = $this->pdo->prepare($sql);
        $sentencia->execute($valores);
        return $sentencia;
    }

    /**
     * @param array<int|string, mixed> $valores
     * @return list<array<string, mixed>>
     */
    public function filas(string $sql, array $valores = []): array
    {
        return array_values($this->ejecutar($sql, $valores)->fetchAll());
    }

    /**
     * @param array<int|string, mixed> $valores
     * @return array<string, mixed>|null
     */
    public function fila(string $sql, array $valores = []): ?array
    {
        return $this->ejecutar($sql, $valores)->fetch() ?: null;
    }

    /** @param array<int|string, mixed> $valores */
    public function valor(string $sql, array $valores = []): mixed
    {
        $valor = $this->ejecutar($sql, $valores)->fetchColumn();
        return $valor === false ? null : $valor;
    }

    /** @param array<int|string, mixed> $valores */
    public function insertar(string $sql, array $valores = []): int
    {
        $this->ejecutar($sql, $valores);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Corre un archivo .sql completo, sentencia por sentencia. Solo se usa
     * para instalar o reiniciar, nunca con datos que escribe un usuario.
     */
    public function correrArchivo(string $archivo): void
    {
        $sql = (string) preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($archivo));
        foreach (preg_split('/;\s*$/m', $sql) ?: [] as $sentencia) {
            if (trim($sentencia) !== '') {
                $this->pdo->exec($sentencia);
            }
        }
    }

    /**
     * Todo o nada: si algo falla, la base de datos queda como estaba.
     *
     * @template T
     * @param callable(): T $trabajo
     * @return T
     */
    public function transaccion(callable $trabajo): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $trabajo();
        }
        $this->pdo->beginTransaction();
        try {
            $resultado = $trabajo();
            $this->pdo->commit();
            return $resultado;
        } catch (Throwable $error) {
            $this->pdo->rollBack();
            throw $error;
        }
    }
}
