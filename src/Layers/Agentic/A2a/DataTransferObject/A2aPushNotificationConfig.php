<?php declare(strict_types=1);

namespace App\Layers\Agentic\A2a\DataTransferObject;

final readonly class A2aPushNotificationConfig
{
    public function __construct(
        public string $url,
        public ?string $token = null
    ) {}

    public function toArray(): array
    {
        return array_filter([
            'url' => $this->url,
            'token' => $this->token,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
