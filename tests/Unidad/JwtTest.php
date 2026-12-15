<?php

declare(strict_types=1);

namespace Receso\Tests\Unidad;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Receso\Dominio\Rol;
use Receso\Nucleo\ErrorHttp;
use Receso\Seguridad\Jwt;

#[TestDox('JWT')]
final class JwtTest extends TestCase
{
    private const USUARIO = ['id' => 2, 'rol' => 'cliente', 'nombre' => 'Valeria Ñ'];

    #[TestDox('Lo que se firma se puede volver a leer')]
    public function testIdaYVuelta(): void
    {
        $quien = (new Jwt())->leer((new Jwt())->crear(self::USUARIO));
        self::assertSame([2, Rol::Cliente, 'Valeria Ñ'], [$quien->id, $quien->rol, $quien->nombre]);
    }

    #[TestDox('Rechaza un token con el rol cambiado a mano')]
    public function testAlterado(): void
    {
        [$cabecera, $datos, $firma] = explode('.', (new Jwt())->crear(self::USUARIO));
        $cambiado = str_replace('cliente', 'admin', (string) base64_decode(strtr($datos, '-_', '+/')));
        $this->expectExceptionObject(ErrorHttp::noAutenticado('El token no es válido.'));
        (new Jwt())->leer("$cabecera." . rtrim(strtr(base64_encode($cambiado), '+/', '-_'), '=') . ".$firma");
    }

    #[TestDox('Rechaza el truco de mandar un token sin firma (alg: none)')]
    public function testSinFirma(): void
    {
        $datos = explode('.', (new Jwt())->crear(self::USUARIO))[1];
        $this->expectException(ErrorHttp::class);
        (new Jwt())->leer(rtrim(base64_encode('{"alg":"none","typ":"JWT"}'), '=') . ".$datos.");
    }

    #[TestDox('Rechaza un token vencido')]
    public function testVencido(): void
    {
        $this->expectExceptionMessage('Tu sesión venció.');
        (new Jwt())->leer((new Jwt())->crear(self::USUARIO, time() - 7200));
    }
}
