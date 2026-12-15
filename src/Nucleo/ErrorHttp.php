<?php

declare(strict_types=1);

namespace Receso\Nucleo;

use RuntimeException;

/** Error que se convierte en una respuesta JSON con su codigo HTTP. */
final class ErrorHttp extends RuntimeException
{
    /** @param array<string, mixed> $extra */
    public function __construct(
        public readonly int $estado,
        public readonly string $clave,
        string $mensaje,
        public readonly array $extra = [],
    ) {
        parent::__construct($mensaje);
    }

    public static function noAutenticado(string $mensaje = 'Inicia sesión para continuar.'): self
    {
        return new self(401, 'no_autenticado', $mensaje);
    }

    public static function prohibido(string $mensaje = 'No tienes permiso para hacer esto.'): self
    {
        return new self(403, 'prohibido', $mensaje);
    }

    public static function noEncontrado(string $mensaje = 'No encontramos lo que buscas.'): self
    {
        return new self(404, 'no_encontrado', $mensaje);
    }

    public static function conflicto(string $mensaje, string $clave = 'conflicto'): self
    {
        return new self(409, $clave, $mensaje);
    }

    /** @param array<string, string> $campos */
    public static function invalido(array $campos): self
    {
        return new self(422, 'datos_invalidos', 'Revisa los datos marcados.', ['campos' => $campos]);
    }
}
