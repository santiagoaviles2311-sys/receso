<?php

declare(strict_types=1);

namespace Receso\Controladores;

use Receso\Dominio\Rol;
use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Nucleo\Validador;
use Receso\Repositorios\MenuRepositorio;
use Receso\Repositorios\RestauranteRepositorio;
use Receso\Repositorios\UsuarioRepositorio;

final class RestauranteControlador
{
    public function __construct(
        private readonly RestauranteRepositorio $restaurantes,
        private readonly MenuRepositorio $menu,
        private readonly UsuarioRepositorio $usuarios,
    ) {
    }

    public function listar(Peticion $peticion): Respuesta
    {
        $p = $peticion->paginacion();
        [$filas, $total] = $this->restaurantes->listar($peticion->filtro('buscar'), false, $p);
        return Respuesta::pagina(array_map(self::presentar(...), $filas), $total, $p);
    }

    public function menu(Peticion $peticion): Respuesta
    {
        $local = $this->restaurantes->buscar($peticion->id());
        if (!$local || !$local['activo']) {
            throw ErrorHttp::noEncontrado('Esa cafetería no existe.');
        }
        $categorias = [];
        foreach ($this->menu->menu($peticion->id()) as $f) {
            $id = (int) $f['categoria_id'];
            $categorias[$id] ??= ['id' => $id, 'nombre' => $f['categoria'], 'productos' => []];
            if ($f['id'] !== null) {
                $categorias[$id]['productos'][] = [
                    'id' => (int) $f['id'], 'nombre' => $f['nombre'], 'descripcion' => $f['descripcion'],
                    'precio' => (float) $f['precio'], 'imagen' => $f['imagen'], 'disponible' => (bool) $f['disponible'],
                ];
            }
        }
        return Respuesta::datos(self::presentar($local) + ['categorias' => array_values($categorias)]);
    }

    public function crear(Peticion $peticion): Respuesta
    {
        $id = $this->restaurantes->crear($this->validar($peticion));
        return Respuesta::datos(
            self::presentar((array) $this->restaurantes->buscar($id)),
            201,
            ['Location' => "/api/v1/restaurantes/$id/menu"]
        );
    }

    /** El admin cambia todo. El dueño solo puede abrir o cerrar su cafeteria. */
    public function modificar(Peticion $peticion): Respuesta
    {
        $id = $peticion->id();
        $this->restaurantes->buscar($id) ?? throw ErrorHttp::noEncontrado('Esa cafetería no existe.');
        if ($peticion->quien()->rol === Rol::Restaurante) {
            if (!$this->restaurantes->esDueno($id, $peticion->quien()->id)) {
                throw ErrorHttp::prohibido('Esa cafetería no es tuya.');
            }
            $this->restaurantes->abrir($id, (new Validador($peticion->datos))->si('abierto'));
        } else {
            $this->restaurantes->modificar($id, $this->validar($peticion));
        }
        return Respuesta::datos(self::presentar((array) $this->restaurantes->buscar($id)));
    }

    public function eliminar(Peticion $peticion): Respuesta
    {
        $this->restaurantes->buscar($peticion->id()) ?? throw ErrorHttp::noEncontrado('Esa cafetería no existe.');
        $this->restaurantes->desactivar($peticion->id());
        return Respuesta::vacia();
    }

    /** @return array<string, mixed> */
    private function validar(Peticion $peticion): array
    {
        $v = new Validador($peticion->datos);
        $datos = [
            'nombre' => $v->texto('nombre', 3, 80, 'el nombre'),
            'descripcion' => $v->texto('descripcion', 0, 160, 'una descripción'),
            'ubicacion' => $v->texto('ubicacion', 3, 100, 'dónde queda'),
            'dueno_id' => $v->entero('dueno_id', 1, 999_999_999, 'Elige quién la administra.'),
            'lat' => $v->decimal('lat', 7, 10, 'La latitud debe estar en Panamá.'),
            'lng' => $v->decimal('lng', -83.1, -77, 'La longitud debe estar en Panamá.'),
            'minutos_cocina' => $v->entero('minutos_cocina', 1, 60, 'Entre 1 y 60 minutos.'),
            'abierto' => (int) $v->si('abierto'),
            'activo' => (int) $v->si('activo'),
        ];
        if ($datos['dueno_id'] && !$this->usuarios->sigueActivo($datos['dueno_id'], Rol::Restaurante)) {
            $v->error('dueno_id', 'Debe ser un usuario activo con rol restaurante.');
        }
        $v->revisar();
        return $datos;
    }

    /**
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function presentar(array $f): array
    {
        return [
            'id' => (int) $f['id'], 'nombre' => $f['nombre'], 'descripcion' => $f['descripcion'],
            'ubicacion' => $f['ubicacion'], 'lat' => (float) $f['lat'], 'lng' => (float) $f['lng'],
            'imagen' => $f['imagen'], 'minutos_cocina' => (int) $f['minutos_cocina'],
            'abierto' => (bool) $f['abierto'], 'dueno_id' => (int) $f['dueno_id'],
            'puntos' => isset($f['puntos']) ? (float) $f['puntos'] : null, 'opiniones' => (int) ($f['opiniones'] ?? 0),
        ];
    }
}
