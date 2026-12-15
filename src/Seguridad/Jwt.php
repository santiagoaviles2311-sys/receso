<?php

declare(strict_types=1);

namespace Receso\Seguridad;

use Receso\Dominio\Rol;
use Receso\Nucleo\Config;
use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Identidad;

/**
 * JWT hecho a mano: cabecera.datos.firma, en base64url y firmado con
 * HMAC-SHA256. Los datos se pueden leer, pero no cambiar: cualquier cambio
 * rompe la firma.
 */
final class Jwt
{
    /** @param array{id: int|string, rol: string, nombre: string} $usuario */
    public function crear(array $usuario, ?int $ahora = null): string
    {
        $ahora ??= time();
        $partes = self::codificar(['alg' => 'HS256', 'typ' => 'JWT']) . '.' . self::codificar([
            'sub' => (int) $usuario['id'],
            'rol' => $usuario['rol'],
            'nombre' => $usuario['nombre'],
            'iat' => $ahora,
            'exp' => $ahora + Config::entero('JWT_MINUTOS', 60) * 60,
        ]);
        return $partes . '.' . self::base64(self::firmar($partes));
    }

    public function leer(string $token): Identidad
    {
        $trozos = explode('.', $token);
        if (count($trozos) !== 3) {
            throw ErrorHttp::noAutenticado('El token no es válido.');
        }
        // La firma se revisa siempre con HS256 y antes de leer los datos. No se
        // mira el "alg" del token: asi no sirve el truco de mandar "alg": "none".
        [$cabecera, $datos, $firma] = $trozos;
        if (!hash_equals(self::base64(self::firmar("$cabecera.$datos")), $firma)) {
            throw ErrorHttp::noAutenticado('El token no es válido.');
        }
        $leido = json_decode((string) base64_decode(strtr($datos, '-_', '+/')), true);
        $rol = is_array($leido) ? Rol::tryFrom((string) ($leido['rol'] ?? '')) : null;
        if (!is_array($leido) || $rol === null) {
            throw ErrorHttp::noAutenticado('El token no es válido.');
        }
        if ((int) $leido['exp'] <= time()) {
            throw new ErrorHttp(401, 'token_vencido', 'Tu sesión venció.');
        }
        return new Identidad((int) $leido['sub'], $rol, (string) $leido['nombre'], (int) $leido['exp']);
    }

    private static function firmar(string $texto): string
    {
        return hash_hmac('sha256', $texto, Config::texto('JWT_SECRETO'), true);
    }

    /** @param array<string, mixed> $datos */
    private static function codificar(array $datos): string
    {
        return self::base64(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private static function base64(string $texto): string
    {
        return rtrim(strtr(base64_encode($texto), '+/', '-_'), '=');
    }
}
