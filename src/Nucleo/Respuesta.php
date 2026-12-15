<?php

declare(strict_types=1);

namespace Receso\Nucleo;

final class Respuesta
{
    /** @var list<string> */
    private array $cookies = [];

    /** @param array<string, string> $cabeceras */
    public function __construct(
        public readonly int $estado = 200,
        public readonly string $cuerpo = '',
        public array $cabeceras = [],
    ) {
    }

    /** @param array<string, string> $cabeceras */
    public static function json(mixed $contenido, int $estado = 200, array $cabeceras = []): self
    {
        return new self(
            $estado,
            json_encode($contenido, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'] + $cabeceras,
        );
    }

    /** @param array<string, string> $cabeceras */
    public static function datos(mixed $datos, int $estado = 200, array $cabeceras = []): self
    {
        return self::json(['datos' => $datos], $estado, $cabeceras);
    }

    /**
     * @param list<mixed> $filas
     * @param array{pagina: int, por_pagina: int} $p
     */
    public static function pagina(array $filas, int $total, array $p): self
    {
        return self::json(['datos' => $filas, 'paginacion' => $p + [
            'total' => $total,
            'paginas' => (int) max(1, ceil($total / $p['por_pagina'])),
        ]]);
    }

    public static function vacia(): self
    {
        return new self(204);
    }

    public static function html(string $html, int $estado = 200): self
    {
        return new self($estado, $html, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** HttpOnly: JavaScript no la puede leer. SameSite: otra pagina no la puede usar. */
    public function conCookie(
        string $nombre,
        string $valor,
        int $segundos,
        bool $segura,
        string $ruta = '/api/v1/auth',
    ): self {
        $this->cookies[] = sprintf(
            '%s=%s; Max-Age=%d; Path=%s; HttpOnly; SameSite=Strict%s',
            $nombre,
            rawurlencode($valor),
            $segundos,
            $ruta,
            $segura ? '; Secure' : ''
        );
        return $this;
    }

    /** @return array<string, mixed> */
    public function leerJson(): array
    {
        $leido = json_decode($this->cuerpo, true);
        return is_array($leido) ? $leido : [];
    }

    public function enviar(): void
    {
        http_response_code($this->estado);
        foreach ($this->cabeceras as $nombre => $valor) {
            header("$nombre: $valor");
        }
        foreach ($this->cookies as $cookie) {
            header("Set-Cookie: $cookie", false);
        }
        echo $this->cuerpo;
    }
}
