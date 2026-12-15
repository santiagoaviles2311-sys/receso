<?php

declare(strict_types=1);

namespace Receso\Controladores;

use Receso\Dominio\Rol;
use Receso\Nucleo\Config;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Nucleo\Validador;
use Receso\Seguridad\Csrf;
use Receso\Servicios\AuthServicio;

final class AuthControlador
{
    public function __construct(private readonly AuthServicio $auth)
    {
    }

    public function registro(Peticion $peticion): Respuesta
    {
        Csrf::revisar($peticion);
        $v = new Validador($peticion->datos);
        $nombre = $v->texto('nombre', 3, 100, 'tu nombre');
        $correo = $v->correo();
        $clave = $v->clave();
        $telefono = $v->telefono();
        $v->revisar();
        return $this->responder($peticion, $this->auth->registrar($nombre, $correo, $clave, $telefono), 201);
    }

    public function login(Peticion $peticion): Respuesta
    {
        Csrf::revisar($peticion);
        $v = new Validador($peticion->datos);
        $correo = $v->correo();
        $clave = $peticion->datos['clave'] ?? '';
        if (!is_string($clave) || $clave === '') {
            $v->error('clave', 'Escribe tu contraseña.');
        }
        $v->revisar();
        return $this->responder($peticion, $this->auth->entrar($correo, is_string($clave) ? $clave : ''));
    }

    /** Entrada rapida para la presentacion. Con APP_DEMO apagado responde 404. */
    public function demo(Peticion $peticion): Respuesta
    {
        Csrf::revisar($peticion);
        $v = new Validador($peticion->datos);
        $rol = $v->opcion('rol', Rol::todos(), 'Elige un rol.');
        $v->revisar();
        return $this->responder($peticion, $this->auth->entrarDemo(Rol::from($rol)));
    }

    public function refresh(Peticion $peticion): Respuesta
    {
        [$token, $rol] = $this->leerRefresh($peticion);
        return $this->responder($peticion, $this->auth->renovar($token, $rol));
    }

    public function logout(Peticion $peticion): Respuesta
    {
        [$token, $rol] = $this->leerRefresh($peticion);
        $this->auth->salir($token);
        $respuesta = Respuesta::vacia();
        return $rol ? $respuesta->conCookie("receso_{$rol->value}", '', 0, $peticion->esSegura()) : $respuesta;
    }

    /**
     * Una app manda el refresh token en el cuerpo; el navegador, en su cookie.
     * Hay una cookie por rol: asi se pueden abrir a la vez el panel del
     * cliente, el de la cafeteria y el del repartidor en el mismo navegador.
     *
     * @return array{string, ?Rol}
     */
    private function leerRefresh(Peticion $peticion): array
    {
        $rol = Rol::tryFrom(is_string($peticion->datos['rol'] ?? null) ? $peticion->datos['rol'] : '');
        $token = $peticion->datos['refresh_token'] ?? null;
        if (is_string($token)) {
            return [$token, $rol];
        }
        Csrf::revisar($peticion);
        return [$rol ? $peticion->cookies["receso_{$rol->value}"] ?? '' : '', $rol];
    }

    /** @param array<string, mixed> $sesion */
    private function responder(Peticion $peticion, array $sesion, int $estado = 200): Respuesta
    {
        $refresh = (string) $sesion['refresh_token'];
        $esNavegador = isset($peticion->cookies[Csrf::COOKIE]);
        if ($esNavegador) {
            // A JavaScript no se le entrega el refresh token: va en una cookie HttpOnly
            unset($sesion['refresh_token']);
        }
        $respuesta = Respuesta::datos($sesion, $estado);
        return $esNavegador ? $respuesta->conCookie(
            "receso_{$sesion['usuario']['rol']}",
            $refresh,
            Config::entero('REFRESH_DIAS', 7) * 86_400,
            $peticion->esSegura()
        ) : $respuesta;
    }
}
