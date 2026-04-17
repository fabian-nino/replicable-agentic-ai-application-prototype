<?php declare(strict_types=1);

namespace App\Interfaces;

use Symfony\Component\Uid\Uuid;

interface RuntimeContextStoreInterface
{
    public function persist(string|Uuid $sessionId, array $context): string;

    public function get(string|Uuid $sessionId): ?array;

    public function forget(string|Uuid $sessionId): void;

    public function pathForSession(string|Uuid $sessionId): string;
}
