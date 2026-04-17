<?php declare(strict_types=1);

namespace App\Layers\Agentic\A2a\DataTransferObject;

final readonly class A2aAgentCapabilities
{
    public function __construct(
        public bool $streaming = false,
        public bool $pushNotifications = true
    ) {}

    public function toArray(): array
    {
        return [
            'streaming' => $this->streaming,
            'pushNotifications' => $this->pushNotifications,
        ];
    }
}
