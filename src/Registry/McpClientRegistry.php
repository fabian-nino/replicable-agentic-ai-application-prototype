<?php declare(strict_types=1);

namespace App\Registry;

use App\Interfaces\ClientInterface;

class McpClientRegistry
{
    private ?array $clients = null;

    public function __construct(
        private readonly iterable $clientsIterator
    )
    {}

    public function getClients(): array
    {
        if ($this->clients !== null) {
            return $this->clients;
        }

        $this->clients = [];

        foreach ($this->clientsIterator as $client) {
            if ($client instanceof ClientInterface) {
                $this->clients[] = $client;
            }
        }

        return $this->clients;
    }
}
