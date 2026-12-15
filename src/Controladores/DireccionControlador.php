<?php

declare(strict_types=1);

namespace Receso\Controladores;

use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Nucleo\Validador;
use Receso\Repositorios\DireccionRepositorio;

final class DireccionControlador
{
    public function __construct(private readonly DireccionRepositorio $direcciones)
    {
    }

    public function listar(Peticion $peticion): Respuesta
    {
        return Respuesta::datos(array_map(
            self::presentar(...),
            $this->direcciones->delUsuario($peticion->quien()->id)
        ));
    }

    public function crear(Peticion $peticion): Respuesta
    {
        $v = new Validador($peticion->datos);
        $alias = $v->texto('alias', 2, 40, 'un nombre corto');
        $detalle = $v->texto('detalle', 3, 120, 'el salón o el punto exacto');
        $lat = $v->decimal('lat', 7, 10, 'Marca el punto en el mapa.');
        $lng = $v->decimal('lng', -83.1, -77, 'Marca el punto en el mapa.');
        $v->revisar();
        $usuario = $peticion->quien()->id;
        $id = $this->direcciones->crear($usuario, $alias, $detalle, $lat, $lng);
        return Respuesta::datos(self::presentar((array) $this->direcciones->buscar($id, $usuario)), 201);
    }

    /**
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function presentar(array $f): array
    {
        return ['id' => (int) $f['id'], 'lat' => (float) $f['lat'], 'lng' => (float) $f['lng']] + $f;
    }
}
