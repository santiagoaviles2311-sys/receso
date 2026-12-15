<?php

declare(strict_types=1);

namespace Receso\Seguridad;

use Receso\Nucleo\BaseDatos;

/** Cuenta cuantas veces pasa algo en una ventana de tiempo. */
final class Limite
{
    public function __construct(private readonly BaseDatos $bd)
    {
    }

    /** Suma uno y devuelve cuantas veces va en esta ventana. */
    public function contar(string $clave, int $segundos): int
    {
        $ventana = intdiv(time(), $segundos) * $segundos;
        $this->bd->ejecutar(
            'INSERT INTO limites_api (clave, ventana) VALUES (?, ?) ON DUPLICATE KEY UPDATE contador = contador + 1',
            [$clave, $ventana]
        );
        if (random_int(1, 200) === 1) {
            $this->bd->ejecutar('DELETE FROM limites_api WHERE ventana < ?', [time() - 3600]);
        }
        return (int) $this->bd->valor(
            'SELECT contador FROM limites_api WHERE clave = ? AND ventana = ?',
            [$clave, $ventana]
        );
    }

    public function olvidar(string $clave): void
    {
        $this->bd->ejecutar('DELETE FROM limites_api WHERE clave = ?', [$clave]);
    }
}
