<?php

declare(strict_types=1);

namespace Receso\Nucleo;

use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

/**
 * Contenedor de dependencias: mira que clases pide el constructor y las
 * crea solo. Cada objeto se crea una vez por peticion.
 */
final class Contenedor
{
    /** @var array<class-string, object> */
    private array $objetos = [];

    /** @var array<class-string, class-string> */
    private array $interfaces = [];

    /**
     * @param class-string $interfaz
     * @param class-string $clase
     */
    public function usar(string $interfaz, string $clase): void
    {
        $this->interfaces[$interfaz] = $clase;
    }

    /** @param class-string $tipo */
    public function poner(string $tipo, object $objeto): void
    {
        $this->objetos[$tipo] = $objeto;
    }

    /**
     * @template T of object
     * @param class-string<T> $tipo
     * @return T
     */
    public function dar(string $tipo): object
    {
        if (!isset($this->objetos[$tipo])) {
            $clase = $this->interfaces[$tipo] ?? $tipo;
            $argumentos = [];
            foreach ((new ReflectionClass($clase))->getConstructor()?->getParameters() ?? [] as $parametro) {
                $pedido = $parametro->getType();
                if ($pedido instanceof ReflectionNamedType && !$pedido->isBuiltin()) {
                    /** @var class-string $nombre */
                    $nombre = $pedido->getName();
                    $argumentos[] = $this->dar($nombre);
                } elseif ($parametro->isDefaultValueAvailable()) {
                    $argumentos[] = $parametro->getDefaultValue();
                } else {
                    throw new RuntimeException("No sé crear \${$parametro->getName()} de $clase");
                }
            }
            $this->objetos[$tipo] = new $clase(...$argumentos);
        }
        /** @var T */
        return $this->objetos[$tipo];
    }
}
