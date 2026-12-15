<?php

declare(strict_types=1);

namespace Receso\Controladores;

use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Repositorios\PagoRepositorio;
use Receso\Repositorios\PedidoRepositorio;

final class AdminControlador
{
    public function __construct(
        private readonly PagoRepositorio $pagos,
        private readonly PedidoRepositorio $pedidos,
    ) {
    }

    public function webhooks(Peticion $peticion): Respuesta
    {
        $p = $peticion->paginacion();
        [$filas, $total] = $this->pagos->bitacora($peticion->filtro('resultado'), $p);
        return Respuesta::pagina(array_map(function (array $f): array {
            $cuerpo = json_decode((string) $f['cuerpo'], true);
            $id = is_array($cuerpo) && is_string($cuerpo['evento_id'] ?? null) ? $cuerpo['evento_id'] : null;
            return [
                'id' => (int) $f['id'], 'evento_id' => $f['evento_id'] ?? $id, 'tipo' => $f['tipo'],
                'firma_valida' => (bool) $f['firma_valida'], 'resultado' => $f['resultado'],
                'codigo_http' => (int) $f['codigo_http'], 'ip' => $f['ip'],
                'pedido_id' => $f['pedido_id'] !== null ? (int) $f['pedido_id'] : null,
                'recibido_en' => str_replace(' ', 'T', (string) $f['recibido_en']) . '-05:00',
                'cuerpo' => $f['cuerpo'],
            ];
        }, $filas), $total, $p);
    }

    public function indicadores(): Respuesta
    {
        $n = $this->pedidos->indicadores();
        $hoy = (array) $n['hoy'];
        $tiempo = (array) $n['a_tiempo'];
        return Respuesta::datos([
            'pedidos_hoy' => (int) $hoy['pedidos'],
            'ventas_hoy' => (float) $hoy['ventas'],
            'entregados_hoy' => (int) $hoy['entregados'],
            'activos' => $n['activos'],
            'minutos_entrega' => $n['minutos_entrega'] !== null ? (float) $n['minutos_entrega'] : null,
            'con_timbre' => (int) $tiempo['total'],
            'antes_del_timbre' => (int) $tiempo['antes'],
            'por_estado' => array_map(intval(...), array_column($n['por_estado'], 'cantidad', 'estado')),
            'mas_pedidos' => array_map(
                fn (array $f): array => ['nombre' => $f['nombre'], 'cantidad' => (int) $f['cantidad']],
                $n['mas_pedidos']
            ),
            'por_restaurante' => array_map(fn (array $f): array => [
                'nombre' => $f['nombre'], 'pedidos' => (int) $f['pedidos'], 'ventas' => (float) $f['ventas'],
            ], $n['por_restaurante']),
        ]);
    }
}
