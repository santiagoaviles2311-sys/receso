<?php

declare(strict_types=1);

namespace Receso\Nucleo;

/**
 * Revisa los datos que llegan y junta todos los errores, para mostrarlos
 * de una vez. Al final, revisar() lanza un 422 si hubo alguno.
 */
final class Validador
{
    /** @var array<string, string> */
    private array $errores = [];

    /** @param array<string, mixed> $datos */
    public function __construct(private readonly array $datos)
    {
    }

    public function tiene(string $campo): bool
    {
        return array_key_exists($campo, $this->datos);
    }

    public function texto(string $campo, int $minimo, int $maximo, string $nombre): string
    {
        $valor = $this->datos[$campo] ?? '';
        $valor = is_string($valor) ? trim($valor) : '';
        $largo = mb_strlen($valor);
        if ($largo < $minimo || $largo > $maximo) {
            $this->errores[$campo] = $minimo > 0 && $largo === 0
                ? "Escribe $nombre."
                : "Usa entre $minimo y $maximo caracteres.";
        }
        return $valor;
    }

    public function correo(string $campo = 'correo'): string
    {
        $valor = mb_strtolower($this->texto($campo, 5, 120, 'tu correo'));
        if (!isset($this->errores[$campo]) && !filter_var($valor, FILTER_VALIDATE_EMAIL)) {
            $this->errores[$campo] = 'Ese correo no parece válido. Ejemplo: nombre@utp.ac.pa';
        }
        return $valor;
    }

    public function clave(string $campo = 'clave'): string
    {
        $valor = $this->datos[$campo] ?? '';
        $valor = is_string($valor) ? $valor : '';
        if (mb_strlen($valor) < 8 || mb_strlen($valor) > 72) {
            $this->errores[$campo] = 'La contraseña debe tener entre 8 y 72 caracteres.';
        } elseif (!preg_match('/\p{L}/u', $valor) || !preg_match('/\d/', $valor)) {
            $this->errores[$campo] = 'Combina letras y al menos un número.';
        }
        return $valor;
    }

    public function telefono(string $campo = 'telefono'): ?string
    {
        $valor = $this->datos[$campo] ?? null;
        if ($valor === null || $valor === '') {
            return null;
        }
        if (!is_string($valor) || !preg_match('/^[0-9]{3,4}-?[0-9]{4}$/', $valor)) {
            $this->errores[$campo] = 'Escribe un teléfono de Panamá. Ejemplo: 6123-4567';
            return null;
        }
        return $valor;
    }

    public function entero(string $campo, int $minimo, int $maximo, string $error): int
    {
        $valor = filter_var($this->datos[$campo] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $minimo, 'max_range' => $maximo],
        ]);
        if ($valor === false) {
            $this->errores[$campo] = $error;
            return 0;
        }
        return $valor;
    }

    public function decimal(string $campo, float $minimo, float $maximo, string $error): float
    {
        $valor = $this->datos[$campo] ?? null;
        $valor = is_int($valor) || is_float($valor) || (is_string($valor) && is_numeric($valor)) ? (float) $valor : null;
        if ($valor === null || $valor < $minimo || $valor > $maximo) {
            $this->errores[$campo] = $error;
            return 0.0;
        }
        return $valor;
    }

    public function si(string $campo, bool $porDefecto = true): bool
    {
        return (bool) filter_var($this->datos[$campo] ?? $porDefecto, FILTER_VALIDATE_BOOL);
    }

    /** @param list<string> $opciones */
    public function opcion(string $campo, array $opciones, string $error): string
    {
        $valor = $this->datos[$campo] ?? '';
        if (!is_string($valor) || !in_array($valor, $opciones, true)) {
            $this->errores[$campo] = $error;
            return '';
        }
        return $valor;
    }

    public function error(string $campo, string $mensaje): void
    {
        $this->errores[$campo] = $mensaje;
    }

    public function revisar(): void
    {
        if ($this->errores) {
            throw ErrorHttp::invalido($this->errores);
        }
    }
}
