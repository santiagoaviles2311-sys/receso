<?php

declare(strict_types=1);

namespace Receso\Tests\Integracion;

use GuzzleHttp\Psr7\Request;
use Ratchet\ConnectionInterface;

/** Un navegador de mentira conectado al servidor WebSocket. */
final class Navegador implements ConnectionInterface
{
    public Request $httpRequest;
    public bool $cerrado = false;

    /** @var list<array<string, mixed>> */
    public array $recibido = [];

    public function __construct(string $origen = 'http://localhost:8080')
    {
        $this->httpRequest = new Request('GET', '/ws', ['Origin' => $origen, 'Host' => 'localhost:8080']);
    }

    /** @param string $data */
    public function send($data): static
    {
        $this->recibido[] = (array) json_decode($data, true);
        return $this;
    }

    public function close(): void
    {
        $this->cerrado = true;
    }

    /** @return list<string> */
    public function tipos(): array
    {
        return array_map(fn (array $m): string => (string) $m['tipo'], $this->recibido);
    }
}
