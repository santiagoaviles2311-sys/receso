<?php

declare(strict_types=1);

namespace Receso\Servicios;

use Receso\Dominio\Rol;
use Receso\Nucleo\Config;
use Receso\Nucleo\ErrorHttp;
use Receso\Repositorios\RestauranteRepositorio;
use Receso\Repositorios\UsuarioRepositorio;
use Receso\Seguridad\Jwt;
use Receso\Seguridad\Limite;

/** Cuentas y sesiones. */
final class AuthServicio
{
    private const INTENTOS = 8;
    private const VENTANA = 300;
    private const GRACIA = 15;

    public function __construct(
        private readonly UsuarioRepositorio $usuarios,
        private readonly RestauranteRepositorio $restaurantes,
        private readonly Jwt $jwt,
        private readonly Limite $limite,
    ) {
    }

    public static function hash(string $clave): string
    {
        return password_hash($clave, PASSWORD_ARGON2ID);
    }

    /** @return array<string, mixed> */
    public function entrar(string $correo, string $clave): array
    {
        if ($this->limite->contar("login:$correo", self::VENTANA) > self::INTENTOS) {
            throw new ErrorHttp(429, 'demasiados_intentos', 'Demasiados intentos. Espera 5 minutos.');
        }
        $usuario = $this->usuarios->porCorreo($correo);

        // Si el correo no existe tambien se calcula un hash, para que tarde lo
        // mismo: asi no se puede adivinar que correos estan registrados.
        $hash = $usuario['clave_hash'] ?? '$argon2id$v=19$m=65536,t=4,p=1$Z0FKbGxYdHU3U2oyeHUxaw$'
            . 'OOER+Rb7aauM3wxx+1xBMNri/NuAu/6CdxMKaGUqeYM';
        if (!password_verify($clave, $hash) || !$usuario || !$usuario['activo']) {
            throw new ErrorHttp(401, 'credenciales', 'El correo o la contraseña no coinciden.');
        }
        $this->limite->olvidar("login:$correo");
        return $this->abrirSesion($usuario);
    }

    /** @return array<string, mixed> */
    public function registrar(string $nombre, string $correo, string $clave, ?string $telefono): array
    {
        if ($this->usuarios->correoOcupado($correo)) {
            throw new ErrorHttp(409, 'correo_ocupado', 'Ya hay una cuenta con ese correo.', [
                'campos' => ['correo' => 'Ya hay una cuenta con ese correo.'],
            ]);
        }
        // El rol nunca viene de la peticion: por aqui solo se crean clientes
        $id = $this->usuarios->crear($nombre, $correo, self::hash($clave), Rol::Cliente, $telefono);
        return $this->abrirSesion((array) $this->usuarios->buscar($id));
    }

    /** @return array<string, mixed> */
    public function entrarDemo(Rol $rol): array
    {
        if (!Config::si('APP_DEMO')) {
            throw ErrorHttp::noEncontrado('Esa ruta no existe.');
        }
        return $this->abrirSesion($this->usuarios->primeroConRol($rol) ?? throw ErrorHttp::noEncontrado());
    }

    /**
     * Cambia un refresh token por una sesion nueva. Cada uno sirve una vez:
     * si alguien presenta uno ya usado, puede ser robado y se cierran todas
     * las sesiones de esa cuenta. Hay unos segundos de gracia por si dos
     * pestañas renuevan a la vez.
     *
     * @return array<string, mixed>
     */
    public function renovar(string $refresh, ?Rol $rol = null): array
    {
        $fila = $refresh !== '' ? $this->usuarios->buscarRefresh(hash('sha256', $refresh)) : null;
        if ($fila === null || $fila['vencido']) {
            throw ErrorHttp::noAutenticado();
        }
        if ($fila['revocado_hace'] !== null && (int) $fila['revocado_hace'] > self::GRACIA) {
            $this->usuarios->revocarTodos((int) $fila['usuario_id']);
            throw ErrorHttp::noAutenticado('Cerramos tu sesión por seguridad. Entra de nuevo.');
        }
        $usuario = $this->usuarios->buscar((int) $fila['usuario_id']);
        if (!$usuario || !$usuario['activo'] || ($rol !== null && $usuario['rol'] !== $rol->value)) {
            throw ErrorHttp::noAutenticado();
        }
        $this->usuarios->revocarRefresh((int) $fila['id']);
        return $this->abrirSesion($usuario);
    }

    public function salir(string $refresh): void
    {
        $fila = $refresh !== '' ? $this->usuarios->buscarRefresh(hash('sha256', $refresh)) : null;
        if ($fila !== null) {
            $this->usuarios->revocarRefresh((int) $fila['id']);
        }
    }

    /**
     * @param array<string, mixed> $usuario
     * @return array<string, mixed>
     */
    private function abrirSesion(array $usuario): array
    {
        $refresh = bin2hex(random_bytes(32));
        $this->usuarios->guardarRefresh((int) $usuario['id'], hash('sha256', $refresh), Config::entero('REFRESH_DIAS', 7));
        $datos = [
            'id' => (int) $usuario['id'],
            'nombre' => (string) $usuario['nombre'],
            'correo' => (string) $usuario['correo'],
            'rol' => (string) $usuario['rol'],
        ];
        if ($usuario['rol'] === Rol::Restaurante->value && $local = $this->restaurantes->delDueno($datos['id'])) {
            $datos['restaurante'] = [
                'id' => (int) $local['id'],
                'nombre' => $local['nombre'],
                'abierto' => (bool) $local['abierto'],
            ];
        }
        return [
            'token' => $this->jwt->crear($datos),
            'refresh_token' => $refresh,
            'vence_en' => Config::entero('JWT_MINUTOS', 60) * 60,
            'usuario' => $datos,
        ];
    }
}
