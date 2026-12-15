<?php

declare(strict_types=1);

namespace Receso\Controladores;

use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Nucleo\Validador;
use Receso\Repositorios\MenuRepositorio;
use Receso\Repositorios\RestauranteRepositorio;

/** La cafeteria administra su propio menu. */
final class MenuControlador
{
    public function __construct(
        private readonly MenuRepositorio $menu,
        private readonly RestauranteRepositorio $restaurantes,
    ) {
    }

    public function crearCategoria(Peticion $peticion): Respuesta
    {
        $local = $this->miLocal($peticion);
        $v = new Validador($peticion->datos);
        $nombre = $v->texto('nombre', 2, 60, 'el nombre');
        $v->revisar();
        if ($this->menu->categoriaRepetida($local, $nombre)) {
            throw ErrorHttp::conflicto('Ya tienes una sección con ese nombre.');
        }
        return Respuesta::datos(['id' => $this->menu->crearCategoria($local, $nombre), 'nombre' => $nombre], 201);
    }

    public function crearProducto(Peticion $peticion): Respuesta
    {
        $d = $this->validar($peticion, $this->miLocal($peticion));
        $id = $this->menu->crearProducto($d['categoria_id'], $d['nombre'], $d['descripcion'], $d['precio']);
        return Respuesta::datos(self::presentar((array) $this->menu->producto($id)), 201);
    }

    public function modificarProducto(Peticion $peticion): Respuesta
    {
        $local = $this->miLocal($peticion);
        $actual = $this->miProducto($peticion, $local);
        // Se puede mandar solo lo que cambia; lo demas se queda como estaba
        $this->menu->modificarProducto($peticion->id(), $this->validar($peticion, $local, $actual));
        return Respuesta::datos(self::presentar((array) $this->menu->producto($peticion->id())));
    }

    public function eliminarProducto(Peticion $peticion): Respuesta
    {
        $this->miProducto($peticion, $this->miLocal($peticion));
        $this->menu->quitarProducto($peticion->id());
        return Respuesta::vacia();
    }

    private function miLocal(Peticion $peticion): int
    {
        $local = $this->restaurantes->delDueno($peticion->quien()->id);
        return (int) ($local['id'] ?? throw ErrorHttp::prohibido('Todavía no tienes una cafetería asignada.'));
    }

    /** @return array<string, mixed> */
    private function miProducto(Peticion $peticion, int $local): array
    {
        $producto = $this->menu->producto($peticion->id()) ?? throw ErrorHttp::noEncontrado('Ese producto no existe.');
        if ((int) $producto['restaurante_id'] !== $local) {
            throw ErrorHttp::prohibido('Ese producto es de otra cafetería.');
        }
        return $producto;
    }

    /**
     * @param array<string, mixed> $actual
     * @return array{categoria_id: int, nombre: string, descripcion: string, precio: float, disponible: int}
     */
    private function validar(Peticion $peticion, int $local, array $actual = []): array
    {
        $v = new Validador($peticion->datos + array_diff_key($actual, ['id' => 0, 'restaurante_id' => 0, 'imagen' => 0]));
        $d = [
            'categoria_id' => $v->entero('categoria_id', 1, 999_999_999, 'Elige una sección.'),
            'nombre' => $v->texto('nombre', 2, 80, 'el nombre'),
            'descripcion' => $v->texto('descripcion', 0, 160, 'una descripción'),
            'precio' => $v->decimal('precio', 0.05, 500, 'El precio debe estar entre B/. 0.05 y B/. 500.'),
            'disponible' => (int) $v->si('disponible'),
        ];
        if ($d['categoria_id'] && $this->menu->duenoDeCategoria($d['categoria_id']) !== $local) {
            $v->error('categoria_id', 'Elige una sección de tu menú.');
        }
        $v->revisar();
        return $d;
    }

    /**
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function presentar(array $f): array
    {
        return [
            'id' => (int) $f['id'], 'categoria_id' => (int) $f['categoria_id'], 'nombre' => $f['nombre'],
            'descripcion' => $f['descripcion'], 'precio' => (float) $f['precio'], 'imagen' => $f['imagen'],
            'disponible' => (bool) $f['disponible'],
        ];
    }
}
