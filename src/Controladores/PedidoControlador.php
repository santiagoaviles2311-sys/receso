<?php

declare(strict_types=1);

namespace Receso\Controladores;

use Receso\Dominio\EstadoPedido;
use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Nucleo\Validador;
use Receso\Repositorios\CuponRepositorio;
use Receso\Repositorios\PedidoRepositorio;
use Receso\Servicios\PedidoServicio;

final class PedidoControlador
{
    public function __construct(
        private readonly PedidoServicio $servicio,
        private readonly PedidoRepositorio $pedidos,
        private readonly CuponRepositorio $cupones,
    ) {
    }

    public function crear(Peticion $peticion): Respuesta
    {
        $v = new Validador($peticion->datos);
        $restaurante = $v->entero('restaurante_id', 1, 999_999_999, 'Elige una cafetería.');
        $direccion = $v->entero('direccion_id', 1, 999_999_999, 'Elige dónde lo recibes.');
        $cupon = mb_strtoupper($v->texto('cupon', 0, 20, 'el cupón'));
        $notas = $v->texto('notas', 0, 160, 'una nota');
        $timbre = $v->tiene('timbre_minutos') && $peticion->datos['timbre_minutos'] !== null
            ? $v->entero('timbre_minutos', 5, 180, 'El timbre debe sonar entre 5 y 180 minutos.')
            : null;
        $items = self::leerItems($peticion->datos['items'] ?? null);
        if ($items === []) {
            $v->error('items', 'Agrega al menos un producto, con cantidades entre 1 y 20.');
        }
        $v->revisar();
        $id = $this->servicio->crear($peticion->quien(), $restaurante, $direccion, $items, $cupon, $notas, $timbre);
        return Respuesta::datos(
            $this->servicio->ver($id, $peticion->quien()),
            201,
            ['Location' => "/api/v1/pedidos/$id"]
        );
    }

    public function listar(Peticion $peticion): Respuesta
    {
        $estado = $peticion->filtro('estado');
        if (!in_array($estado, ['', 'activos', 'terminados'], true) && !EstadoPedido::tryFrom($estado)) {
            throw ErrorHttp::invalido(['estado' => 'Ese estado no existe.']);
        }
        $p = $peticion->paginacion();
        [$filas, $total] = $this->pedidos->listar($peticion->quien(), $estado, $p);
        return Respuesta::pagina($this->servicio->presentarVarios($filas, $peticion->quien()), $total, $p);
    }

    public function ver(Peticion $peticion): Respuesta
    {
        return Respuesta::datos($this->servicio->ver($peticion->id(), $peticion->quien()));
    }

    public function pagar(Peticion $peticion): Respuesta
    {
        $this->servicio->reintentarPago($peticion->id(), $peticion->quien());
        return $this->ver($peticion);
    }

    public function cambiarEstado(Peticion $peticion): Respuesta
    {
        $v = new Validador($peticion->datos);
        $estado = $v->opcion('estado', array_column(EstadoPedido::cases(), 'value'), 'Ese estado no existe.');
        $v->revisar();
        $this->servicio->cambiarEstado($peticion->id(), EstadoPedido::from($estado), $peticion->quien());
        return $this->ver($peticion);
    }

    public function disponibles(Peticion $peticion): Respuesta
    {
        return Respuesta::datos($this->servicio->presentarVarios($this->pedidos->disponibles(), $peticion->quien()));
    }

    public function tomar(Peticion $peticion): Respuesta
    {
        $this->servicio->tomar($peticion->id(), $peticion->quien());
        return $this->ver($peticion);
    }

    public function ubicacion(Peticion $peticion): Respuesta
    {
        $v = new Validador($peticion->datos);
        $lat = $v->decimal('lat', -90, 90, 'Latitud no válida.');
        $lng = $v->decimal('lng', -180, 180, 'Longitud no válida.');
        $v->revisar();
        $this->servicio->ubicar($peticion->id(), $peticion->quien(), $lat, $lng);
        return Respuesta::vacia();
    }

    public function entregar(Peticion $peticion): Respuesta
    {
        $pin = $peticion->datos['pin'] ?? '';
        if (!is_string($pin) || !preg_match('/^\d{4}$/', $pin)) {
            throw ErrorHttp::invalido(['pin' => 'El PIN son 4 números.']);
        }
        $this->servicio->entregar($peticion->id(), $peticion->quien(), $pin);
        return $this->ver($peticion);
    }

    public function calificar(Peticion $peticion): Respuesta
    {
        $v = new Validador($peticion->datos);
        $local = $v->entero('puntos_restaurante', 1, 5, 'De 1 a 5 estrellas.');
        $repartidor = $v->entero('puntos_repartidor', 1, 5, 'De 1 a 5 estrellas.');
        $comentario = $v->texto('comentario', 0, 200, 'un comentario');
        $v->revisar();
        $this->servicio->calificar($peticion->id(), $peticion->quien(), $local, $repartidor, $comentario);
        return Respuesta::datos(['calificado' => true], 201);
    }

    public function cupon(Peticion $peticion): Respuesta
    {
        $cupon = $this->cupones->vigente(mb_strtoupper($peticion->partes['codigo'] ?? ''));
        if (!$cupon) {
            throw ErrorHttp::noEncontrado('Ese cupón no existe, venció o ya se agotó.');
        }
        return Respuesta::datos([
            'codigo' => $cupon['codigo'],
            'porcentaje' => (int) $cupon['porcentaje'],
            'vence_en' => $cupon['vence_en'],
        ]);
    }

    /** @return array<int, int> producto_id => cantidad, o vacio si algo viene mal */
    private static function leerItems(mixed $items): array
    {
        $limpio = [];
        foreach (is_array($items) ? array_slice($items, 0, 30) : [] as $item) {
            $id = filter_var($item['producto_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $cantidad = filter_var($item['cantidad'] ?? null, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1, 'max_range' => 20],
            ]);
            if ($id === false || $cantidad === false || ($limpio[$id] ?? 0) + $cantidad > 20) {
                return [];
            }
            $limpio[$id] = ($limpio[$id] ?? 0) + $cantidad;
        }
        return $limpio;
    }
}
