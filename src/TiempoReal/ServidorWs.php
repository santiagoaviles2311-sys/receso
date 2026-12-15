<?php

declare(strict_types=1);

namespace Receso\TiempoReal;

use Exception;
use PDOException;
use Psr\Http\Message\RequestInterface;
use Ratchet\ConnectionInterface;
use Ratchet\MessageComponentInterface;
use Receso\Nucleo\Contenedor;
use Receso\Nucleo\ErrorHttp;
use Receso\Nucleo\BaseDatos;
use Receso\Nucleo\Identidad;
use Receso\Seguridad\Jwt;
use SplObjectStorage;

/**
 * Mantiene las conexiones abiertas y reparte los avisos. Solo empuja datos:
 * toda accion del usuario entra por la API REST.
 *
 * Un cliente se conecta, manda su JWT y pide canales:
 *   {"tipo":"autenticar","token":"..."}  -> {"tipo":"autenticado"}
 *   {"tipo":"suscribir","canal":"pedido.12"} -> {"tipo":"suscrito"} o {"tipo":"rechazado"}
 */
final class ServidorWs implements MessageComponentInterface
{
    private const SEGUNDOS_PARA_ENTRAR = 10;
    private const MAXIMO_CANALES = 40;
    private const MAXIMO_MENSAJES = 60;

    /** @var SplObjectStorage<ConnectionInterface, array{quien: ?Identidad, canales: array<string, true>, desde: int, mensajes: int}> */
    private SplObjectStorage $clientes;

    private Contenedor $contenedor;
    private int $ultimo;

    /** Los avisos hasta aqui son de antes de arrancar y no se reparten */
    private int $piso;

    /** @var array<int, true> Avisos recientes que ya se repartieron */
    private array $enviados = [];

    public function __construct()
    {
        $this->clientes = new SplObjectStorage();
        $this->contenedor = new Contenedor();
        $this->ultimo = (int) $this->bd()->valor('SELECT COALESCE(MAX(id), 0) FROM eventos');
        $this->piso = $this->ultimo;
    }

    public function onOpen(ConnectionInterface $conexion): void
    {
        // Otra pagina web no debe poder abrir un canal a nombre del usuario
        $peticion = $conexion->httpRequest ?? null;
        $origen = $peticion instanceof RequestInterface ? $peticion->getHeaderLine('Origin') : '';
        $propio = $peticion instanceof RequestInterface ? $peticion->getHeaderLine('Host') : '';
        $puerto = parse_url($origen, PHP_URL_PORT);
        $deDonde = parse_url($origen, PHP_URL_HOST) . ($puerto ? ":$puerto" : '');
        if ($origen === '' || strcasecmp($deDonde, $propio) !== 0) {
            $this->registrar("origen rechazado: $origen");
            $conexion->close();
            return;
        }
        $this->clientes[$conexion] = ['quien' => null, 'canales' => [], 'desde' => time(), 'mensajes' => 0];
    }

    /** @param string $mensaje */
    public function onMessage(ConnectionInterface $conexion, $mensaje): void
    {
        if (!isset($this->clientes[$conexion])) {
            return;
        }
        $cliente = $this->clientes[$conexion];
        $cliente['mensajes']++;
        $this->clientes[$conexion] = $cliente;
        if (strlen((string) $mensaje) > 4096 || $cliente['mensajes'] > self::MAXIMO_MENSAJES) {
            $conexion->close();
            return;
        }
        $datos = json_decode((string) $mensaje, true);
        $tipo = is_array($datos) ? $datos['tipo'] ?? '' : '';
        $valor = fn (string $campo): string => is_string($datos[$campo] ?? null) ? $datos[$campo] : '';
        match ($tipo) {
            'autenticar' => $this->autenticar($conexion, $valor('token')),
            'suscribir' => $this->suscribir($conexion, $valor('canal')),
            'dejar' => $this->dejar($conexion, $valor('canal')),
            default => self::mandar($conexion, ['tipo' => 'error', 'mensaje' => 'No entiendo ese mensaje.']),
        };
    }

    public function onClose(ConnectionInterface $conexion): void
    {
        unset($this->clientes[$conexion]);
    }

    public function onError(ConnectionInterface $conexion, Exception $error): void
    {
        $this->registrar('error: ' . $error->getMessage());
        $conexion->close();
    }

    private function autenticar(ConnectionInterface $conexion, string $token): void
    {
        try {
            $quien = $this->contenedor->dar(Jwt::class)->leer($token);
        } catch (ErrorHttp) {
            self::mandar($conexion, ['tipo' => 'rechazado', 'mensaje' => 'El token no es válido.']);
            $conexion->close();
            return;
        }
        $cliente = $this->clientes[$conexion];
        $cliente['quien'] = $quien;
        $this->clientes[$conexion] = $cliente;
        self::mandar($conexion, ['tipo' => 'autenticado', 'rol' => $quien->rol->value]);
        $this->registrar("entro {$quien->nombre} ({$quien->rol->value}), hay {$this->clientes->count()} conectados");
    }

    private function suscribir(ConnectionInterface $conexion, string $canal): void
    {
        $cliente = $this->clientes[$conexion];
        $puede = $cliente['quien'] !== null
            && count($cliente['canales']) < self::MAXIMO_CANALES
            && $this->conBaseDeDatos(
                fn (): bool => $this->contenedor->dar(Permisos::class)->puedeEscuchar($cliente['quien'], $canal)
            );
        if ($puede !== true) {
            self::mandar($conexion, ['tipo' => 'rechazado', 'canal' => $canal, 'mensaje' => 'No puedes escuchar ese canal.']);
            return;
        }
        $cliente['canales'][$canal] = true;
        $this->clientes[$conexion] = $cliente;
        self::mandar($conexion, ['tipo' => 'suscrito', 'canal' => $canal]);
    }

    private function dejar(ConnectionInterface $conexion, string $canal): void
    {
        $cliente = $this->clientes[$conexion];
        unset($cliente['canales'][$canal]);
        $this->clientes[$conexion] = $cliente;
    }

    /**
     * Lee los avisos nuevos y los manda a quien escucha cada canal. Vuelve a
     * mirar los ultimos 50 porque una transaccion lenta puede guardar el
     * aviso 10 despues del 11; "enviados" evita repetirlos.
     */
    public function repartir(): void
    {
        $mayor = $this->conBaseDeDatos(fn (): int => (int) $this->bd()->valor('SELECT COALESCE(MAX(id), 0) FROM eventos'));
        if ($mayor !== null && $mayor < $this->ultimo) {
            // La tabla se vacio (reinicio de los datos): todo lo que entre es nuevo
            $this->ultimo = $this->piso = 0;
            $this->enviados = [];
        }
        $nuevos = $this->conBaseDeDatos(fn (): array => $this->bd()->filas(
            'SELECT id, canal, tipo, datos FROM eventos WHERE id > ? ORDER BY id LIMIT 500',
            [max($this->piso, $this->ultimo - 50)]
        ));
        foreach ($nuevos ?? [] as $evento) {
            $id = (int) $evento['id'];
            if (isset($this->enviados[$id])) {
                continue;
            }
            $this->enviados[$id] = true;
            $this->ultimo = max($this->ultimo, $id);
            foreach ($this->clientes as $conexion) {
                if (isset($this->clientes[$conexion]['canales'][$evento['canal']])) {
                    self::mandar($conexion, [
                        'tipo' => $evento['tipo'],
                        'canal' => $evento['canal'],
                        'datos' => json_decode((string) $evento['datos'], true),
                    ]);
                }
            }
        }
        if (count($this->enviados) > 400) {
            $this->enviados = array_slice($this->enviados, -200, null, true);
        }
    }

    /** Cierra a quien no se identifica o ya vencio, y borra avisos viejos. */
    public function limpiar(): void
    {
        $fuera = [];
        foreach ($this->clientes as $conexion) {
            $cliente = $this->clientes[$conexion];
            $vencido = $cliente['quien'] === null
                ? time() - $cliente['desde'] > self::SEGUNDOS_PARA_ENTRAR
                : $cliente['quien']->expira <= time();
            if ($vencido) {
                $fuera[] = $conexion;
                continue;
            }
            $cliente['mensajes'] = 0;
            $this->clientes[$conexion] = $cliente;
        }
        array_walk($fuera, fn (ConnectionInterface $c) => $c->close());
        $this->conBaseDeDatos(
            fn () => $this->bd()->ejecutar('DELETE FROM eventos WHERE creado_en < NOW() - INTERVAL 1 HOUR')
        );
    }

    /**
     * Si MySQL se reinicia, este proceso no debe caerse: vuelve a conectarse
     * en el siguiente intento.
     *
     * @template T
     * @param callable(): T $trabajo
     * @return T|null
     */
    private function conBaseDeDatos(callable $trabajo): mixed
    {
        try {
            return $trabajo();
        } catch (PDOException $error) {
            $this->registrar('base de datos: ' . $error->getMessage());
            $this->contenedor = new Contenedor();
            return null;
        }
    }

    private function bd(): BaseDatos
    {
        return $this->contenedor->dar(BaseDatos::class);
    }

    /** @param array<string, mixed> $datos */
    private static function mandar(ConnectionInterface $conexion, array $datos): void
    {
        $conexion->send(json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function registrar(string $texto): void
    {
        echo date('H:i:s') . "  $texto\n";
    }
}
