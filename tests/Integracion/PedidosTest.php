<?php

declare(strict_types=1);

namespace Receso\Tests\Integracion;

use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Pedidos')]
final class PedidosTest extends Caso
{
    #[TestDox('Crea el pedido con el total correcto: productos, envío y cupón')]
    public function testTotalCorrecto(): void
    {
        // 1 sancocho (3.75) + 2 carimañolas (2.50) = 6.25, menos 20 %, más 0.75 de envío
        $r = $this->crearPedido(['cupon' => 'receso20']);
        $p = $r->leerJson()['datos'];
        self::assertSame(201, $r->estado);
        self::assertSame([6.25, 1.25, 0.75, 5.75], [$p['subtotal'], $p['descuento'], $p['envio'], $p['total']]);
        self::assertSame('PENDIENTE_PAGO', $p['estado']);
        self::assertStringContainsString('firma=', $p['pago_url']);
    }

    #[TestDox('Ignora el precio que mande el navegador')]
    public function testPrecioDelCliente(): void
    {
        $r = $this->crearPedido(['total' => 0.01, 'items' => [['producto_id' => 5, 'cantidad' => 1, 'precio' => 0.01]]]);
        self::assertSame(4.5, $r->leerJson()['datos']['total']);
    }

    #[TestDox('Rechaza productos que no existen, de otra cafetería o sin cantidad válida')]
    public function testProductosInvalidos(): void
    {
        foreach ([[99999, 1], [8, 1], [5, 0], [5, 21], [5, -2]] as [$producto, $cantidad]) {
            $r = $this->crearPedido(['items' => [['producto_id' => $producto, 'cantidad' => $cantidad]]]);
            self::assertSame(422, $r->estado, "producto $producto, cantidad $cantidad");
            self::assertArrayHasKey('items', $r->leerJson()['error']['campos']);
        }
        self::assertSame(422, $this->crearPedido(['items' => []])->estado);
    }

    #[TestDox('No vende lo agotado ni con la cafetería cerrada')]
    public function testAgotadoYCerrado(): void
    {
        $this->pedir('PUT', '/api/v1/productos/5', ['disponible' => false], 'rosa');
        self::assertSame('agotado', $this->crearPedido()->leerJson()['error']['codigo']);
        $this->pedir('PUT', '/api/v1/restaurantes/1', ['abierto' => false], 'rosa');
        $r = $this->crearPedido();
        self::assertSame(409, $r->estado);
        self::assertSame('cerrado', $r->leerJson()['error']['codigo']);
    }

    #[TestDox('Rechaza un cupón vencido y la dirección de otra persona')]
    public function testCuponYDireccion(): void
    {
        self::assertArrayHasKey('cupon', $this->crearPedido(['cupon' => 'VENCIDO'])->leerJson()['error']['campos']);
        self::assertArrayHasKey('direccion_id', $this->crearPedido(['direccion_id' => 3])->leerJson()['error']['campos']);
    }

    #[TestDox('Recorre todos los estados hasta entregarse con el PIN')]
    public function testRecorridoCompleto(): void
    {
        $creado = $this->crearPedido()->leerJson()['datos'];
        $id = $creado['id'];
        self::assertSame(200, $this->webhook($id)->estado);
        foreach (['ACEPTADO', 'EN_PREPARACION', 'LISTO'] as $estado) {
            $r = $this->pedir('PATCH', "/api/v1/pedidos/$id/estado", ['estado' => $estado], 'rosa');
            self::assertSame($estado, $r->leerJson()['datos']['estado']);
        }
        self::assertSame(200, $this->pedir('POST', "/api/v1/pedidos/$id/tomar", correo: 'kevin')->estado);
        self::assertSame(204, $this->pedir('POST', "/api/v1/pedidos/$id/ubicacion", ['lat' => 9.02, 'lng' => -79.53], 'kevin')->estado);
        $r = $this->pedir('POST', "/api/v1/pedidos/$id/entregar", ['pin' => $creado['pin']], 'kevin');
        self::assertSame('ENTREGADO', $r->leerJson()['datos']['estado']);
        self::assertCount(7, $r->leerJson()['datos']['historial']);
    }

    #[TestDox('Un salto de estado responde 409 y dice cuáles sí se permiten')]
    public function testTransicionInvalida(): void
    {
        $id = $this->pedidoEn('PAGADO');
        $r = $this->pedir('PATCH', "/api/v1/pedidos/$id/estado", ['estado' => 'LISTO'], 'rosa');
        self::assertSame(409, $r->estado);
        self::assertSame(['ACEPTADO', 'RECHAZADO'], $r->leerJson()['error']['permitidos']);
        self::assertSame('PAGADO', $this->estadoDe($id));
    }

    #[TestDox('El cliente no puede marcar su pedido como pagado')]
    public function testClienteNoSePaga(): void
    {
        $id = $this->pedidoEn('PENDIENTE_PAGO');
        $r = $this->pedir('PATCH', "/api/v1/pedidos/$id/estado", ['estado' => 'PAGADO'], 'valeria');
        self::assertSame(403, $r->estado);
        self::assertSame('PENDIENTE_PAGO', $this->estadoDe($id));
    }

    #[TestDox('Nadie ve ni mueve un pedido ajeno')]
    public function testPedidoAjeno(): void
    {
        $id = $this->pedidoEn('PAGADO');
        self::assertSame(403, $this->pedir('GET', "/api/v1/pedidos/$id", correo: 'oscar')->estado);
        self::assertSame(403, $this->pedir('GET', "/api/v1/pedidos/$id", correo: 'ivan')->estado);
        self::assertSame(
            403,
            $this->pedir('PATCH', "/api/v1/pedidos/$id/estado", ['estado' => 'ACEPTADO'], 'ivan')->estado
        );
    }

    #[TestDox('El PIN solo lo recibe el cliente')]
    public function testPinPrivado(): void
    {
        $id = $this->pedidoEn('EN_CAMINO');
        self::assertArrayHasKey('pin', $this->pedir('GET', "/api/v1/pedidos/$id", correo: 'valeria')->leerJson()['datos']);
        foreach (['rosa', 'kevin', 'admin'] as $otro) {
            self::assertArrayNotHasKey('pin', $this->pedir('GET', "/api/v1/pedidos/$id", correo: $otro)->leerJson()['datos']);
        }
    }

    #[TestDox('Solo un repartidor se queda con el pedido')]
    public function testUnSoloRepartidor(): void
    {
        $id = $this->pedidoEn('LISTO');
        $this->bd->ejecutar("UPDATE pedidos SET estado = 'ENTREGADO' WHERE repartidor_id IS NOT NULL");
        self::assertSame(200, $this->pedir('POST', "/api/v1/pedidos/$id/tomar", correo: 'kevin')->estado);
        $r = $this->pedir('POST', "/api/v1/pedidos/$id/tomar", correo: 'yaritza');
        self::assertSame([409, 'ya_tomado'], [$r->estado, $r->leerJson()['error']['codigo']]);
    }

    #[TestDox('Al quinto PIN equivocado la entrega se bloquea')]
    public function testPinBloqueado(): void
    {
        $id = $this->pedidoEn('EN_CAMINO');
        $pin = (string) $this->bd->valor('SELECT pin_entrega FROM pedidos WHERE id = ?', [$id]);
        $malo = $pin === '0000' ? '1111' : '0000';
        for ($i = 4; $i >= 0; $i--) {
            $r = $this->pedir('POST', "/api/v1/pedidos/$id/entregar", ['pin' => $malo], 'kevin');
            self::assertSame($i, $r->leerJson()['error']['intentos']);
        }
        // Ya ni con el correcto: lo cierra el administrador
        self::assertSame(422, $this->pedir('POST', "/api/v1/pedidos/$id/entregar", ['pin' => $pin], 'kevin')->estado);
        $r = $this->pedir('PATCH', "/api/v1/pedidos/$id/estado", ['estado' => 'ENTREGADO'], 'admin');
        self::assertSame(200, $r->estado);
    }

    #[TestDox('Se califica una sola vez y solo si ya se entregó')]
    public function testCalificar(): void
    {
        $datos = ['puntos_restaurante' => 5, 'puntos_repartidor' => 4];
        $id = $this->pedidoEn('EN_CAMINO');
        self::assertSame(409, $this->pedir('POST', "/api/v1/pedidos/$id/calificacion", $datos, 'valeria')->estado);
        $this->bd->ejecutar("UPDATE pedidos SET estado = 'ENTREGADO' WHERE id = ?", [$id]);
        self::assertSame(201, $this->pedir('POST', "/api/v1/pedidos/$id/calificacion", $datos, 'valeria')->estado);
        self::assertSame(409, $this->pedir('POST', "/api/v1/pedidos/$id/calificacion", $datos, 'valeria')->estado);
    }
}
