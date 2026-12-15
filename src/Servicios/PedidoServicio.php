<?php

declare(strict_types=1);

namespace Receso\Servicios;

use DateTimeImmutable;
use Receso\Dominio\Dinero;
use Receso\Dominio\EstadoPedido;
use Receso\Dominio\Rol;
use Receso\Nucleo\BaseDatos;
use Receso\Nucleo\Config;
use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Identidad;
use Receso\Repositorios\CuponRepositorio;
use Receso\Repositorios\DireccionRepositorio;
use Receso\Repositorios\MenuRepositorio;
use Receso\Repositorios\PagoRepositorio;
use Receso\Repositorios\PedidoRepositorio;
use Receso\Repositorios\RestauranteRepositorio;
use Receso\TiempoReal\Permisos;
use Receso\TiempoReal\Publicador;

/** Las reglas del negocio: crear, pagar, mover y entregar un pedido. */
final class PedidoServicio
{
    private const INTENTOS_PIN = 5;
    private const METROS_POR_MINUTO = 75;

    public function __construct(
        private readonly BaseDatos $bd,
        private readonly PedidoRepositorio $pedidos,
        private readonly MenuRepositorio $menu,
        private readonly RestauranteRepositorio $restaurantes,
        private readonly DireccionRepositorio $direcciones,
        private readonly CuponRepositorio $cupones,
        private readonly PagoRepositorio $pagos,
        private readonly Publicador $publicador,
    ) {
    }

    /**
     * @param array<int, int> $items producto_id => cantidad
     */
    public function crear(
        Identidad $cliente,
        int $restauranteId,
        int $direccionId,
        array $items,
        string $cupon,
        string $notas,
        ?int $timbre,
    ): int {
        $local = $this->restaurantes->buscar($restauranteId);
        if (!$local || !$local['activo']) {
            throw ErrorHttp::noEncontrado('Esa cafetería no existe.');
        }
        if (!$local['abierto']) {
            throw ErrorHttp::conflicto("{$local['nombre']} está cerrada en este momento.", 'cerrado');
        }
        if (!$this->direcciones->buscar($direccionId, $cliente->id)) {
            throw ErrorHttp::invalido(['direccion_id' => 'Elige una de tus direcciones.']);
        }

        // Los precios salen de la base de datos, nunca de lo que mande el navegador
        $productos = $this->menu->productosDe($restauranteId, array_keys($items));
        $subtotal = 0;
        foreach ($items as $id => $cantidad) {
            if (!isset($productos[$id])) {
                throw ErrorHttp::invalido(['items' => 'Uno de los productos no es de esta cafetería.']);
            }
            if (!$productos[$id]['disponible']) {
                throw ErrorHttp::conflicto("{$productos[$id]['nombre']} se agotó. Quítalo del carrito.", 'agotado');
            }
            $subtotal += Dinero::centavos((string) $productos[$id]['precio']) * $cantidad;
        }

        return $this->bd->transaccion(function () use (
            $cliente,
            $restauranteId,
            $direccionId,
            $items,
            $productos,
            $subtotal,
            $cupon,
            $notas,
            $timbre
        ): int {
            $vale = $cupon !== '' ? $this->cupones->vigente($cupon, bloquear: true) : null;
            if ($cupon !== '' && $vale === null) {
                throw ErrorHttp::invalido(['cupon' => 'Ese cupón no existe, venció o ya se agotó.']);
            }
            $id = $this->pedidos->crear([
                'cliente_id' => $cliente->id,
                'restaurante_id' => $restauranteId,
                'direccion_id' => $direccionId,
                'cupon_id' => $vale['id'] ?? null,
                'subtotal' => Dinero::texto($subtotal),
                'envio' => Config::texto('COSTO_ENVIO', '0.75'),
                'descuento' => Dinero::texto($vale ? Dinero::porcentaje($subtotal, (int) $vale['porcentaje']) : 0),
                'notas' => $notas,
                'timbre' => $timbre,
                'pin' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            ]);
            foreach ($items as $productoId => $cantidad) {
                $this->pedidos->agregarDetalle($id, $productoId, $cantidad, (string) $productos[$productoId]['precio']);
            }
            $this->pedidos->anotar($id, null, EstadoPedido::PendientePago, $cliente->id);
            $this->nuevoPago($id);
            return $id;
        });
    }

    /** Despues de un pago rechazado, abre un intento nuevo. */
    public function reintentarPago(int $id, Identidad $cliente): void
    {
        $this->bd->transaccion(function () use ($id, $cliente): void {
            $pedido = $this->exigir($this->pedidos->bloquear($id), $cliente);
            $estado = EstadoPedido::from((string) $pedido['estado']);
            if ($estado === EstadoPedido::PendientePago) {
                return;
            }
            $this->mover($pedido, EstadoPedido::PendientePago, $cliente->id);
            $this->nuevoPago($id);
        });
    }

    /** Cambio de estado pedido desde la API: aceptar, rechazar, preparar, listo o cancelar. */
    public function cambiarEstado(int $id, EstadoPedido $nuevo, Identidad $quien): void
    {
        $this->bd->transaccion(function () use ($id, $nuevo, $quien): void {
            $pedido = $this->exigir($this->pedidos->bloquear($id), $quien);
            if (!in_array($quien->rol, $nuevo->loPone(), true)) {
                throw ErrorHttp::prohibido("Tu rol no puede pasar un pedido a {$nuevo->value}.");
            }
            $this->mover($pedido, $nuevo, $quien->id);
            if ($nuevo === EstadoPedido::Rechazado) {
                $this->pagos->reembolsar($id);
            }
        });
    }

    /** Lo llama el webhook. Devuelve false si el pedido ya no esperaba el pago. */
    public function aplicarPago(int $id, EstadoPedido $nuevo): bool
    {
        $pedido = $this->pedidos->bloquear($id);
        if (!$pedido || !EstadoPedido::from((string) $pedido['estado'])->puedePasarA($nuevo)) {
            return false;
        }
        $this->mover($pedido, $nuevo, null);
        return true;
    }

    public function tomar(int $id, Identidad $repartidor): void
    {
        $this->bd->transaccion(function () use ($id, $repartidor): void {
            if ($this->pedidos->llevaOtro($repartidor->id)) {
                throw ErrorHttp::conflicto('Primero entrega el pedido que llevas.', 'ya_lleva_uno');
            }
            if (!$this->pedidos->tomar($id, $repartidor->id)) {
                if (!$this->pedidos->buscar($id)) {
                    throw ErrorHttp::noEncontrado('Ese pedido no existe.');
                }
                throw ErrorHttp::conflicto('Otro repartidor lo tomó antes.', 'ya_tomado');
            }
            $this->mover((array) $this->pedidos->buscar($id), EstadoPedido::EnCamino, $repartidor->id);
        });
    }

    public function ubicar(int $id, Identidad $repartidor, float $lat, float $lng): void
    {
        $pedido = $this->exigir($this->pedidos->buscar($id), $repartidor);
        if ($pedido['estado'] !== EstadoPedido::EnCamino->value) {
            throw ErrorHttp::conflicto('Este pedido ya no va en camino.');
        }
        $this->bd->transaccion(function () use ($id, $lat, $lng): void {
            $this->pedidos->guardarUbicacion($id, $lat, $lng);
            $this->publicador->publicar("pedido.$id", 'UbicacionRepartidor', [
                'pedido_id' => $id, 'lat' => $lat, 'lng' => $lng,
            ]);
        });
    }

    /** El repartidor solo puede cerrar la entrega con el PIN que tiene el cliente. */
    public function entregar(int $id, Identidad $repartidor, string $pin): void
    {
        $quedan = $this->bd->transaccion(function () use ($id, $repartidor, $pin): ?int {
            $pedido = $this->exigir($this->pedidos->bloquear($id), $repartidor);
            if ($pedido['estado'] !== EstadoPedido::EnCamino->value) {
                throw ErrorHttp::conflicto('Este pedido no está en camino.');
            }
            if ((int) $pedido['intentos_pin'] >= self::INTENTOS_PIN) {
                return 0;
            }
            if (!hash_equals((string) $pedido['pin_entrega'], $pin)) {
                $this->pedidos->sumarIntento($id);
                return self::INTENTOS_PIN - 1 - (int) $pedido['intentos_pin'];
            }
            $this->mover($pedido, EstadoPedido::Entregado, $repartidor->id);
            return null;
        });
        // El error se lanza fuera de la transaccion: dentro, se perderia la cuenta
        if ($quedan !== null) {
            throw new ErrorHttp(
                422,
                $quedan > 0 ? 'pin_incorrecto' : 'pin_bloqueado',
                $quedan > 0
                    ? "Ese PIN no es. Te quedan $quedan " . ($quedan === 1 ? 'intento.' : 'intentos.')
                    : 'Se acabaron los intentos. El administrador debe cerrar esta entrega.',
                ['intentos' => $quedan]
            );
        }
    }

    public function calificar(int $id, Identidad $cliente, int $local, int $repartidor, string $comentario): void
    {
        $pedido = $this->exigir($this->pedidos->buscar($id), $cliente);
        if ($pedido['estado'] !== EstadoPedido::Entregado->value) {
            throw ErrorHttp::conflicto('Podrás calificar cuando recibas el pedido.');
        }
        if ($pedido['puntos_restaurante'] !== null) {
            throw ErrorHttp::conflicto('Ya calificaste este pedido.');
        }
        $this->pedidos->calificar($id, $local, $repartidor, $comentario);
    }

    /** @return array<string, mixed> */
    public function ver(int $id, Identidad $quien): array
    {
        $fila = $this->exigir($this->pedidos->buscar($id), $quien);
        $pedido = $this->presentar($fila, $this->pedidos->detalles([$id])[$id] ?? [], $quien);
        $pedido['historial'] = array_map(fn (array $h): array => [
            'de' => $h['de_estado'],
            'a' => $h['a_estado'],
            'en' => self::fecha((string) $h['creado_en']),
            'quien' => $h['quien'] ?? 'Banco (webhook)',
        ], $this->pedidos->historial($id));
        $lugar = $this->pedidos->ultimaUbicacion($id);
        $pedido['ubicacion'] = $lugar ? ['lat' => (float) $lugar['lat'], 'lng' => (float) $lugar['lng']] : null;

        $pago = $this->pagos->ultimo($id);
        $pedido['pago'] = $pago ? ['estado' => $pago['estado'], 'referencia' => $pago['referencia']] : null;
        if ($quien->rol === Rol::Cliente && $pedido['estado'] === EstadoPedido::PendientePago->value && $pago) {
            $pedido['pago_url'] = Banco::enlace((string) $pago['referencia'], (string) $pago['monto'], $id);
        }
        return $pedido;
    }

    /**
     * @param list<array<string, mixed>> $filas
     * @return list<array<string, mixed>>
     */
    public function presentarVarios(array $filas, Identidad $quien): array
    {
        $detalles = $this->pedidos->detalles(array_map(fn (array $f): int => (int) $f['id'], $filas));
        return array_map(
            fn (array $fila): array => $this->presentar($fila, $detalles[(int) $fila['id']] ?? [], $quien),
            $filas
        );
    }

    /**
     * Da forma al pedido para la API. El PIN solo se le muestra al cliente.
     *
     * @param array<string, mixed> $f
     * @param list<array<string, mixed>> $detalle
     * @return array<string, mixed>
     */
    private function presentar(array $f, array $detalle, Identidad $quien): array
    {
        $metros = self::metros((float) $f['r_lat'], (float) $f['r_lng'], (float) $f['d_lat'], (float) $f['d_lng']);
        $minutos = (int) $f['minutos_cocina'] + (int) ceil($metros / self::METROS_POR_MINUTO) + 2;
        $pedido = [
            'id' => (int) $f['id'],
            'estado' => $f['estado'],
            'creado_en' => self::fecha((string) $f['creado_en']),
            'timbre_en' => $f['timbre_en'] ? self::fecha((string) $f['timbre_en']) : null,
            'llega_aprox' => self::fecha((string) $f['creado_en'], $minutos),
            'metros' => $metros,
            'restaurante' => [
                'id' => (int) $f['restaurante_id'], 'nombre' => $f['restaurante'], 'ubicacion' => $f['ubicacion'],
                'lat' => (float) $f['r_lat'], 'lng' => (float) $f['r_lng'],
            ],
            'cliente' => ['nombre' => $f['cliente'], 'telefono' => $f['cliente_telefono']],
            'direccion' => [
                'alias' => $f['alias'], 'detalle' => $f['detalle'],
                'lat' => (float) $f['d_lat'], 'lng' => (float) $f['d_lng'],
            ],
            'repartidor' => $f['repartidor']
                ? ['nombre' => $f['repartidor'], 'telefono' => $f['repartidor_telefono']]
                : null,
            'subtotal' => (float) $f['subtotal'],
            'envio' => (float) $f['envio'],
            'descuento' => (float) $f['descuento'],
            'total' => (float) $f['total'],
            'cupon' => $f['cupon'],
            'notas' => $f['notas'],
            'calificado' => $f['puntos_restaurante'] !== null,
            'detalle' => array_map(fn (array $d): array => [
                'producto_id' => (int) $d['producto_id'], 'nombre' => $d['nombre'], 'imagen' => $d['imagen'],
                'cantidad' => (int) $d['cantidad'], 'precio' => (float) $d['precio_unitario'],
            ], $detalle),
        ];
        if ($quien->rol === Rol::Cliente) {
            $pedido['pin'] = $f['pin_entrega'];
        }
        return $pedido;
    }

    /**
     * El unico lugar donde un pedido cambia de estado: revisa la maquina de
     * estados, guarda el historial y avisa en vivo.
     *
     * @param array<string, mixed> $pedido
     */
    private function mover(array $pedido, EstadoPedido $nuevo, ?int $usuarioId): void
    {
        $id = (int) $pedido['id'];
        $actual = EstadoPedido::from((string) $pedido['estado']);
        if (!$actual->puedePasarA($nuevo)) {
            throw new ErrorHttp(
                409,
                'transicion_invalida',
                "Un pedido {$actual->value} no puede pasar a {$nuevo->value}.",
                ['estado' => $actual->value, 'permitidos' => array_column($actual->siguientes(), 'value')]
            );
        }
        $this->pedidos->cambiarEstado($id, $actual, $nuevo, $usuarioId);

        $datos = ['pedido_id' => $id, 'estado' => $nuevo->value, 'anterior' => $actual->value];
        $local = "restaurante.{$pedido['restaurante_id']}";
        $this->publicador->publicar("pedido.$id", 'EstadoPedidoActualizado', $datos);
        if ($nuevo === EstadoPedido::Pagado) {
            $this->publicador->publicar($local, 'NuevoPedido', $datos);
        } elseif ($actual !== EstadoPedido::PendientePago && $actual !== EstadoPedido::PagoFallido) {
            $this->publicador->publicar($local, 'EstadoPedidoActualizado', $datos);
        }
        if ($nuevo === EstadoPedido::Listo) {
            $this->publicador->publicar('repartidores', 'PedidoDisponible', $datos);
        } elseif ($nuevo === EstadoPedido::EnCamino) {
            $this->publicador->publicar('repartidores', 'PedidoTomado', $datos);
        }
        $this->publicador->publicar('admin', 'IndicadoresActualizados', $datos);
    }

    private function nuevoPago(int $pedidoId): void
    {
        $total = (string) ($this->pedidos->buscar($pedidoId)['total'] ?? '0');
        $this->pagos->crear($pedidoId, 'REC-' . strtoupper(bin2hex(random_bytes(8))), $total);
    }

    /**
     * El pedido existe y la persona participa en el.
     *
     * @param array<string, mixed>|null $pedido
     * @return array<string, mixed>
     */
    private function exigir(?array $pedido, Identidad $quien): array
    {
        if ($pedido === null) {
            throw ErrorHttp::noEncontrado('Ese pedido no existe.');
        }
        if (!Permisos::participa($pedido, $quien)) {
            throw ErrorHttp::prohibido('Ese pedido no es tuyo.');
        }
        return $pedido;
    }

    /** Distancia entre dos puntos del mapa (formula de haversine). */
    public static function metros(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;
        return (int) round(2 * 6_371_000 * asin(sqrt($a)));
    }

    private static function fecha(string $fecha, int $masMinutos = 0): string
    {
        return (new DateTimeImmutable("$fecha -05:00"))->modify("+$masMinutos minutes")->format(DATE_ATOM);
    }
}
