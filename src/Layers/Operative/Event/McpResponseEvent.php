<?php declare(strict_types=1);

namespace App\Layers\Operative\Event;

use Symfony\Contracts\EventDispatcher\Event;

class McpResponseEvent extends Event
{
    public const NAME = 'mcp.response.received';

    public function __construct(
        private readonly array $payload
    ) {}

    public function getPayload(): array
    {
        return $this->payload;
    }
}