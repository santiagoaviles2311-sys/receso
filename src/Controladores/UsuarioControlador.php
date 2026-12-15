<?php

declare(strict_types=1);

namespace Receso\Controladores;

use Receso\Dominio\Rol;
use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Nucleo\Validador;
use Receso\Repositorios\UsuarioRepositorio;
use Receso\Servicios\AuthServicio;

/** CRUD de usuarios, solo para el administrador. */
final class UsuarioControlador
{
    public function __construct(private readonly UsuarioRepositorio $usuarios)
    {
    }

    public function listar(Peticion $peticion): Respuesta
    {
        $p = $peticion->paginacion();
        $rol = Rol::tryFrom($peticion->filtro('rol'))->value ?? '';
        [$filas, $total] = $this->usuarios->listar($rol, $peticion->filtro('buscar'), $p);
        return Respuesta::pagina(array_map(self::presentar(...), $filas), $total, $p);
    }

    public function crear(Peticion $peticion): Respuesta
    {
        $v = new Validador($peticion->datos);
        [$nombre, $correo, $rol, $telefono] = $this->leer($v, 0);
        $clave = $v->clave();
        $v->revisar();
        $id = $this->usuarios->crear($nombre, $correo, AuthServicio::hash($clave), Rol::from($rol), $telefono);
        return Respuesta::datos(self::presentar((array) $this->usuarios->buscar($id)), 201);
    }

    public function modificar(Peticion $peticion): Respuesta
    {
        $id = $peticion->id();
        $this->usuarios->buscar($id) ?? throw ErrorHttp::noEncontrado('Ese usuario no existe.');
        $v = new Validador($peticion->datos);
        [$nombre, $correo, $rol, $telefono] = $this->leer($v, $id);
        $clave = ($peticion->datos['clave'] ?? '') !== '' ? $v->clave() : '';
        $activo = $v->si('activo');
        if ($id === $peticion->quien()->id && (!$activo || $rol !== Rol::Admin->value)) {
            $v->error('rol', 'No puedes quitarte a ti mismo el acceso.');
        }
        $v->revisar();
        $this->usuarios->modificar($id, $nombre, $correo, $rol, $telefono, $activo);
        if ($clave !== '') {
            $this->usuarios->cambiarClave($id, AuthServicio::hash($clave));
            $this->usuarios->revocarTodos($id);
        }
        return Respuesta::datos(self::presentar((array) $this->usuarios->buscar($id)));
    }

    /** Desactiva la cuenta. No se borra: sus pedidos quedarian sin dueño. */
    public function eliminar(Peticion $peticion): Respuesta
    {
        $id = $peticion->id();
        $u = $this->usuarios->buscar($id) ?? throw ErrorHttp::noEncontrado('Ese usuario no existe.');
        if ($id === $peticion->quien()->id) {
            throw ErrorHttp::conflicto('No puedes desactivar tu propia cuenta.');
        }
        $this->usuarios->modificar(
            $id,
            (string) $u['nombre'],
            (string) $u['correo'],
            (string) $u['rol'],
            $u['telefono'],
            false
        );
        $this->usuarios->revocarTodos($id);
        return Respuesta::vacia();
    }

    /** @return array{string, string, string, ?string} */
    private function leer(Validador $v, int $id): array
    {
        $nombre = $v->texto('nombre', 3, 100, 'el nombre');
        $correo = $v->correo();
        $rol = $v->opcion('rol', Rol::todos(), 'Elige un rol.');
        $telefono = $v->telefono();
        if ($this->usuarios->correoOcupado($correo, $id)) {
            $v->error('correo', 'Ya hay una cuenta con ese correo.');
        }
        return [$nombre, $correo, $rol, $telefono];
    }

    /**
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function presentar(array $f): array
    {
        return [
            'id' => (int) $f['id'], 'nombre' => $f['nombre'], 'correo' => $f['correo'], 'rol' => $f['rol'],
            'telefono' => $f['telefono'], 'activo' => (bool) $f['activo'],
        ];
    }
}
