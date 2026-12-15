<?php

declare(strict_types=1);

namespace Receso\Nucleo;

/** Todo lo que llega en una peticion HTTP, ya leido y ordenado. */
final class Peticion
{
    /** @var array<string, string> Partes variables de la ruta: {id}, {codigo} */
    public array $partes = [];

    /** Lo llena el middleware Autenticar. */
    public ?Identidad $identidad = null;

    /**
     * @param array<string, mixed> $consulta
     * @param array<string, mixed> $datos
     * @param array<string, string> $cabeceras
     * @param array<string, string> $cookies
     */
    public function __construct(
        public readonly string $metodo,
        public readonly string $ruta,
        public readonly array $consulta = [],
        public readonly array $datos = [],
        public readonly array $cabeceras = [],
        public readonly array $cookies = [],
        public readonly string $ip = '127.0.0.1',
        public readonly string $cuerpo = '',
    ) {
    }

    public static function delServidor(): self
    {
        // getallheaders y no $_SERVER: Apache no pasa "Authorization" a las variables
        $cabeceras = [];
        foreach (getallheaders() as $nombre => $valor) {
            $cabeceras[strtolower((string) $nombre)] = (string) $valor;
        }

        // Si el JSON viene mal escrito queda null y los datos quedan vacios:
        // la validacion respondera que faltan campos.
        $cuerpo = (string) file_get_contents('php://input', length: 100_000);
        $json = json_decode($cuerpo, true);

        // Detras del tunel todos llegan desde 127.0.0.1. Solo en ese caso se
        // confia en la cabecera donde Cloudflare dice la IP verdadera.
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $real = $cabeceras['cf-connecting-ip'] ?? '';
        if (in_array($ip, ['127.0.0.1', '::1'], true) && filter_var($real, FILTER_VALIDATE_IP)) {
            $ip = $real;
        }

        $ruta = rtrim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $ruta === '' ? '/' : $ruta,
            $_GET,
            is_array($json) ? $json : [],
            $cabeceras,
            array_filter($_COOKIE, is_string(...)),
            $ip,
            $cuerpo,
        );
    }

    public function cabecera(string $nombre): string
    {
        return $this->cabeceras[strtolower($nombre)] ?? '';
    }

    public function id(): int
    {
        return (int) ($this->partes['id'] ?? 0);
    }

    /** Quien hace la peticion. Solo se llama en rutas protegidas. */
    public function quien(): Identidad
    {
        return $this->identidad ?? throw ErrorHttp::noAutenticado();
    }

    /** @return array{pagina: int, por_pagina: int} */
    public function paginacion(): array
    {
        $numero = fn (string $clave, int $defecto): int => filter_var(
            $this->consulta[$clave] ?? $defecto,
            FILTER_VALIDATE_INT
        ) ?: $defecto;
        return [
            'pagina' => max(1, $numero('pagina', 1)),
            'por_pagina' => min(50, max(1, $numero('por_pagina', 20))),
        ];
    }

    public function filtro(string $clave): string
    {
        $valor = $this->consulta[$clave] ?? '';
        return is_string($valor) ? trim($valor) : '';
    }

    public function esSegura(): bool
    {
        return $this->cabecera('x-forwarded-proto') === 'https';
    }
}
