<?php

declare(strict_types=1);

namespace Receso\Controladores;

use Receso\Dominio\Rol;
use Receso\Nucleo\Config;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Nucleo\Vista;
use Receso\Repositorios\RestauranteRepositorio;
use Receso\Seguridad\Csrf;

/** Entrega las paginas HTML. Los datos privados los pide luego cada panel a la API. */
final class PaginaControlador
{
    private const PANELES = [
        'cliente' => 'Pedir',
        'restaurante' => 'Cocina',
        'repartidor' => 'Reparto',
        'admin' => 'Administración',
    ];

    public function __construct(private readonly RestauranteRepositorio $restaurantes)
    {
    }

    public function inicio(Peticion $peticion): Respuesta
    {
        [$locales] = $this->restaurantes->listar('', false, ['pagina' => 1, 'por_pagina' => 3]);
        return $this->mostrar($peticion, 'inicio', [
            'titulo' => 'Receso',
            'locales' => $locales,
            'guionPagina' => 'inicio',
            'cuerpo' => 'pagina-inicio',
        ]);
    }

    public function entrar(Peticion $peticion): Respuesta
    {
        $rol = Rol::tryFrom($peticion->filtro('rol'))->value ?? '';
        return $this->mostrar($peticion, 'entrar', ['titulo' => 'Entrar', 'rol' => $rol, 'guionPagina' => 'entrar']);
    }

    public function panel(Peticion $peticion): Respuesta
    {
        $rol = ltrim($peticion->ruta, '/');
        return $this->mostrar($peticion, 'panel', [
            'titulo' => self::PANELES[$rol],
            'rol' => $rol,
            'guionPagina' => $rol,
        ]);
    }

    /** @param array<string, mixed> $datos */
    private function mostrar(Peticion $peticion, string $vista, array $datos): Respuesta
    {
        $semilla = $peticion->cookies[Csrf::COOKIE] ?? '';
        $nueva = !preg_match('/^[0-9a-f]{32}$/', $semilla);
        $semilla = $nueva ? bin2hex(random_bytes(16)) : $semilla;
        $respuesta = Vista::mostrar($vista, $datos + [
            'csrf' => Csrf::token($semilla),
            'demo' => Config::si('APP_DEMO'),
        ]);
        return $nueva
            ? $respuesta->conCookie(Csrf::COOKIE, $semilla, 30 * 86_400, $peticion->esSegura(), '/')
            : $respuesta;
    }
}
