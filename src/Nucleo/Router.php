<?php

declare(strict_types=1);

namespace Receso\Nucleo;

use Receso\Middleware\Middleware;

/**
 * Router propio con expresiones regulares. Convierte /pedidos/{id} en un
 * patron, busca la ruta y la pasa por sus middlewares antes de llegar al
 * controlador.
 */
final class Router
{
    /** @var list<array{metodo: string, patron: string, accion: array{class-string, string}, capas: list<Middleware>}> */
    private array $rutas = [];

    /** Se antepone a las rutas que se agreguen desde ese momento */
    public string $prefijo = '';

    public function __construct(private readonly Contenedor $contenedor)
    {
    }

    /**
     * @param array{class-string, string} $accion
     * @param list<Middleware> $capas
     */
    public function agregar(string $metodo, string $ruta, array $accion, array $capas = []): void
    {
        $patron = str_replace('{id}', '(?<id>\d{1,9})', $this->prefijo . $ruta);
        $patron = preg_replace('/\{(\w+)\}/', '(?<$1>[\w-]{1,40})', $patron);
        $this->rutas[] = ['metodo' => $metodo, 'patron' => "#^$patron$#", 'accion' => $accion, 'capas' => $capas];
    }

    public function despachar(Peticion $peticion): Respuesta
    {
        $permitidos = [];
        foreach ($this->rutas as $ruta) {
            if (!preg_match($ruta['patron'], $peticion->ruta, $partes)) {
                continue;
            }
            if ($ruta['metodo'] !== $peticion->metodo) {
                $permitidos[] = $ruta['metodo'];
                continue;
            }
            $peticion->partes = array_filter($partes, is_string(...), ARRAY_FILTER_USE_KEY);
            [$clase, $metodo] = $ruta['accion'];
            $siguiente = fn (Peticion $p): Respuesta => $this->contenedor->dar($clase)->$metodo($p);

            // Los middlewares envuelven al controlador como capas de cebolla
            foreach (array_reverse($ruta['capas']) as $capa) {
                $siguiente = fn (Peticion $p): Respuesta => $capa->procesar($p, $siguiente);
            }
            return $siguiente($peticion);
        }
        if ($permitidos) {
            throw new ErrorHttp(405, 'metodo_no_permitido', 'Ese método no existe para esta ruta.', [
                'permitidos' => array_values(array_unique($permitidos)),
            ]);
        }
        throw ErrorHttp::noEncontrado('Esa ruta no existe.');
    }
}
