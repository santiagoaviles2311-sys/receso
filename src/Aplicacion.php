<?php

declare(strict_types=1);

namespace Receso;

use Receso\Controladores\AdminControlador;
use Receso\Controladores\AuthControlador;
use Receso\Controladores\DireccionControlador;
use Receso\Controladores\MenuControlador;
use Receso\Controladores\PaginaControlador;
use Receso\Controladores\PedidoControlador;
use Receso\Controladores\RestauranteControlador;
use Receso\Controladores\UsuarioControlador;
use Receso\Controladores\WebhookControlador;
use Receso\Dominio\Rol;
use Receso\Middleware\Autenticar;
use Receso\Middleware\ExigirRol;
use Receso\Middleware\LimitarPeticiones;
use Receso\Middleware\Middleware;
use Receso\Nucleo\Contenedor;
use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\Peticion;
use Receso\Nucleo\Respuesta;
use Receso\Nucleo\Router;
use Receso\Nucleo\Vista;
use Receso\TiempoReal\Publicador;
use Receso\TiempoReal\PublicadorTabla;
use Throwable;

/** Junta las piezas: crea el contenedor, declara las rutas y atiende la peticion. */
final class Aplicacion
{
    public readonly Contenedor $contenedor;

    public function __construct(?Contenedor $contenedor = null)
    {
        $this->contenedor = $contenedor ?? new Contenedor();
        $this->contenedor->usar(Publicador::class, PublicadorTabla::class);
    }

    public function atender(Peticion $peticion): Respuesta
    {
        $esApi = str_starts_with($peticion->ruta, '/api/') || str_starts_with($peticion->ruta, '/webhooks/');
        try {
            return $this->rutas()->despachar($peticion);
        } catch (ErrorHttp $error) {
            return $this->error($error, $esApi);
        } catch (Throwable $error) {
            // El detalle queda en el registro del servidor; afuera no se cuenta nada
            error_log((string) $error);
            return $this->error(new ErrorHttp(500, 'error_interno', 'Algo falló de nuestro lado. Intenta otra vez.'), $esApi);
        }
    }

    private function error(ErrorHttp $error, bool $esApi): Respuesta
    {
        if (!$esApi) {
            return Vista::mostrar('error', ['titulo' => 'Receso', 'mensaje' => $error->getMessage()], $error->estado);
        }
        $cabeceras = match ($error->estado) {
            401 => ['WWW-Authenticate' => 'Bearer'],
            405 => ['Allow' => implode(', ', (array) ($error->extra['permitidos'] ?? []))],
            429 => ['Retry-After' => (string) ($error->extra['espera_segundos'] ?? 60)],
            default => [],
        };
        return Respuesta::json(
            ['error' => ['codigo' => $error->clave, 'mensaje' => $error->getMessage()] + $error->extra],
            $error->estado,
            $cabeceras
        );
    }

    private function rutas(): Router
    {
        $router = new Router($this->contenedor);
        $sesion = $this->contenedor->dar(Autenticar::class);
        $limite = $this->contenedor->dar(LimitarPeticiones::class);
        $libre = [$limite];
        /** @return list<Middleware> */
        $solo = fn (Rol ...$roles): array => [$sesion, $limite, new ExigirRol(...$roles)];
        $todos = [$sesion, $limite];

        $api = function (string $metodo, string $ruta, array $accion, array $capas) use ($router): void {
            $router->agregar($metodo, "/api/v1$ruta", $accion, $capas);
        };

        $api('POST', '/auth/registro', [AuthControlador::class, 'registro'], $libre);
        $api('POST', '/auth/login', [AuthControlador::class, 'login'], $libre);
        $api('POST', '/auth/demo', [AuthControlador::class, 'demo'], $libre);
        $api('POST', '/auth/refresh', [AuthControlador::class, 'refresh'], $libre);
        $api('POST', '/auth/logout', [AuthControlador::class, 'logout'], $libre);

        $api('GET', '/restaurantes', [RestauranteControlador::class, 'listar'], $libre);
        $api('GET', '/restaurantes/{id}/menu', [RestauranteControlador::class, 'menu'], $libre);
        $api('POST', '/restaurantes', [RestauranteControlador::class, 'crear'], $solo(Rol::Admin));
        $api('PUT', '/restaurantes/{id}', [RestauranteControlador::class, 'modificar'], $solo(Rol::Admin, Rol::Restaurante));
        $api('DELETE', '/restaurantes/{id}', [RestauranteControlador::class, 'eliminar'], $solo(Rol::Admin));

        $api('POST', '/categorias', [MenuControlador::class, 'crearCategoria'], $solo(Rol::Restaurante));
        $api('POST', '/productos', [MenuControlador::class, 'crearProducto'], $solo(Rol::Restaurante));
        $api('PUT', '/productos/{id}', [MenuControlador::class, 'modificarProducto'], $solo(Rol::Restaurante));
        $api('DELETE', '/productos/{id}', [MenuControlador::class, 'eliminarProducto'], $solo(Rol::Restaurante));

        $api('GET', '/direcciones', [DireccionControlador::class, 'listar'], $solo(Rol::Cliente));
        $api('POST', '/direcciones', [DireccionControlador::class, 'crear'], $solo(Rol::Cliente));

        $api('POST', '/pedidos', [PedidoControlador::class, 'crear'], $solo(Rol::Cliente));
        $api('GET', '/pedidos', [PedidoControlador::class, 'listar'], $todos);
        $api('GET', '/pedidos/disponibles', [PedidoControlador::class, 'disponibles'], $solo(Rol::Repartidor));
        $api('GET', '/pedidos/{id}', [PedidoControlador::class, 'ver'], $todos);
        $api('POST', '/pedidos/{id}/pago', [PedidoControlador::class, 'pagar'], $solo(Rol::Cliente));
        $api('PATCH', '/pedidos/{id}/estado', [PedidoControlador::class, 'cambiarEstado'], $todos);
        $api('POST', '/pedidos/{id}/tomar', [PedidoControlador::class, 'tomar'], $solo(Rol::Repartidor));
        $api('POST', '/pedidos/{id}/ubicacion', [PedidoControlador::class, 'ubicacion'], $solo(Rol::Repartidor));
        $api('POST', '/pedidos/{id}/entregar', [PedidoControlador::class, 'entregar'], $solo(Rol::Repartidor));
        $api('POST', '/pedidos/{id}/calificacion', [PedidoControlador::class, 'calificar'], $solo(Rol::Cliente));
        $api('GET', '/cupones/{codigo}', [PedidoControlador::class, 'cupon'], $solo(Rol::Cliente));

        $api('GET', '/usuarios', [UsuarioControlador::class, 'listar'], $solo(Rol::Admin));
        $api('POST', '/usuarios', [UsuarioControlador::class, 'crear'], $solo(Rol::Admin));
        $api('PUT', '/usuarios/{id}', [UsuarioControlador::class, 'modificar'], $solo(Rol::Admin));
        $api('DELETE', '/usuarios/{id}', [UsuarioControlador::class, 'eliminar'], $solo(Rol::Admin));
        $api('GET', '/webhook-eventos', [AdminControlador::class, 'webhooks'], $solo(Rol::Admin));
        $api('GET', '/indicadores', [AdminControlador::class, 'indicadores'], $solo(Rol::Admin));

        $router->agregar('POST', '/webhooks/pagos', [WebhookControlador::class, 'pagos']);

        $router->agregar('GET', '/', [PaginaControlador::class, 'inicio']);
        $router->agregar('GET', '/entrar', [PaginaControlador::class, 'entrar']);
        foreach (Rol::todos() as $rol) {
            $router->agregar('GET', "/$rol", [PaginaControlador::class, 'panel']);
        }
        return $router;
    }
}
