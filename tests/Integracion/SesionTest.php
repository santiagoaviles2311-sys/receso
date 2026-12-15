<?php

declare(strict_types=1);

namespace Receso\Tests\Integracion;

use PHPUnit\Framework\Attributes\TestDox;
use Receso\Nucleo\Config;
use Receso\Seguridad\Csrf;

#[TestDox('Sesión y permisos')]
final class SesionTest extends Caso
{
    private const CUENTA = ['nombre' => 'Ana Prueba', 'correo' => 'ana@receso.test', 'clave' => 'abc-12345'];

    #[TestDox('Entra con la contraseña correcta y recibe un token')]
    public function testLoginCorrecto(): void
    {
        $this->pedir('POST', '/api/v1/auth/registro', self::CUENTA);
        $r = $this->pedir('POST', '/api/v1/auth/login', self::CUENTA);
        self::assertSame(200, $r->estado);
        self::assertSame('cliente', $r->leerJson()['datos']['usuario']['rol']);
        self::assertCount(3, explode('.', $r->leerJson()['datos']['token']));
    }

    #[TestDox('Responde 401 igual si falla la contraseña o si el correo no existe')]
    public function testLoginIncorrecto(): void
    {
        $this->pedir('POST', '/api/v1/auth/registro', self::CUENTA);
        $mala = $this->pedir('POST', '/api/v1/auth/login', ['clave' => 'otra-99999'] + self::CUENTA);
        $nadie = $this->pedir('POST', '/api/v1/auth/login', ['correo' => 'nadie@receso.test'] + self::CUENTA);
        self::assertSame(401, $mala->estado);
        self::assertSame($mala->leerJson(), $nadie->leerJson());
    }

    #[TestDox('Bloquea el login después de 8 intentos fallidos')]
    public function testFuerzaBruta(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->pedir('POST', '/api/v1/auth/login', ['correo' => 'x@receso.test', 'clave' => "mala-$i"]);
        }
        $r = $this->pedir('POST', '/api/v1/auth/login', ['correo' => 'x@receso.test', 'clave' => 'mala-9']);
        self::assertSame(429, $r->estado);
    }

    #[TestDox('Nadie se registra como administrador aunque lo pida')]
    public function testRegistroSinRol(): void
    {
        $r = $this->pedir('POST', '/api/v1/auth/registro', self::CUENTA + ['rol' => 'admin']);
        self::assertSame(201, $r->estado);
        self::assertSame('cliente', $r->leerJson()['datos']['usuario']['rol']);
    }

    #[TestDox('La contraseña se guarda con Argon2id, nunca en texto')]
    public function testHash(): void
    {
        $this->pedir('POST', '/api/v1/auth/registro', self::CUENTA);
        $hash = $this->bd->valor('SELECT clave_hash FROM usuarios WHERE correo = ?', [self::CUENTA['correo']]);
        self::assertStringStartsWith('$argon2id$', (string) $hash);
    }

    #[TestDox('Un refresh token robado y ya usado cierra todas las sesiones')]
    public function testRefreshReusado(): void
    {
        $viejo = $this->pedir('POST', '/api/v1/auth/registro', self::CUENTA)->leerJson()['datos']['refresh_token'];
        $nuevo = $this->pedir('POST', '/api/v1/auth/refresh', ['refresh_token' => $viejo]);
        self::assertSame(200, $nuevo->estado);

        // Pasan los segundos de gracia y alguien presenta el viejo
        $this->bd->ejecutar('UPDATE refresh_tokens SET revocado_en = NOW() - INTERVAL 1 MINUTE WHERE revocado_en IS NOT NULL');
        self::assertSame(401, $this->pedir('POST', '/api/v1/auth/refresh', ['refresh_token' => $viejo])->estado);
        $este = $nuevo->leerJson()['datos']['refresh_token'];
        $this->bd->ejecutar('UPDATE refresh_tokens SET revocado_en = NOW() - INTERVAL 1 MINUTE WHERE revocado_en IS NOT NULL');
        self::assertSame(401, $this->pedir('POST', '/api/v1/auth/refresh', ['refresh_token' => $este])->estado);
    }

    #[TestDox('En el navegador el refresh token va en una cookie HttpOnly y no en el JSON')]
    public function testCookie(): void
    {
        $token = Csrf::token('semilla');
        $r = $this->pedir(
            'POST',
            '/api/v1/auth/registro',
            self::CUENTA,
            cabeceras: ['x-csrf-token' => $token],
            cookies: ['receso_csrf' => 'semilla']
        );
        self::assertSame(201, $r->estado);
        self::assertArrayNotHasKey('refresh_token', $r->leerJson()['datos']);
    }

    #[TestDox('Rechaza un formulario mandado desde otra página (CSRF)')]
    public function testCsrf(): void
    {
        $r = $this->pedir('POST', '/api/v1/auth/registro', self::CUENTA, cookies: ['receso_csrf' => 'semilla']);
        self::assertSame(403, $r->estado);
    }

    #[TestDox('Sin token responde 401')]
    public function testSinToken(): void
    {
        self::assertSame(401, $this->pedir('GET', '/api/v1/pedidos')->estado);
    }

    #[TestDox('Con un rol que no corresponde responde 403')]
    public function testRolEquivocado(): void
    {
        self::assertSame(403, $this->pedir('GET', '/api/v1/usuarios', correo: 'valeria')->estado);
        self::assertSame(403, $this->pedir('GET', '/api/v1/pedidos/disponibles', correo: 'rosa')->estado);
        self::assertSame(403, $this->pedir('POST', '/api/v1/pedidos', correo: 'kevin')->estado);
        self::assertSame(200, $this->pedir('GET', '/api/v1/usuarios', correo: 'admin')->estado);
    }

    #[TestDox('Al desactivar una cuenta, su token deja de servir al instante')]
    public function testDesactivada(): void
    {
        $this->pedir('DELETE', '/api/v1/usuarios/' . $this->idDe('oscar'), correo: 'admin');
        self::assertSame(401, $this->pedir('GET', '/api/v1/pedidos', correo: 'oscar')->estado);
    }

    #[TestDox('La entrada de demostración desaparece con APP_DEMO apagado')]
    public function testDemoApagada(): void
    {
        self::assertSame(200, $this->pedir('POST', '/api/v1/auth/demo', ['rol' => 'admin'])->estado);
        Config::poner('APP_DEMO', 'false');
        try {
            self::assertSame(404, $this->pedir('POST', '/api/v1/auth/demo', ['rol' => 'admin'])->estado);
        } finally {
            Config::poner('APP_DEMO', 'true');
        }
    }
}
