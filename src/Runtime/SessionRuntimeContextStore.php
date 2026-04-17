<?php declare(strict_types=1);

namespace App\Runtime;

use App\Interfaces\RuntimeContextStoreInterface;
use Symfony\Component\Uid\Uuid;

final class SessionRuntimeContextStore implements RuntimeContextStoreInterface
{
    private readonly string $storageDir;

    public function __construct(?string $storageDir = null)
    {
        $this->storageDir = $storageDir ?? dirname(__DIR__, 2) . '/var/runtime-context';
    }

    public function persist(string|Uuid $sessionId, array $context): string
    {
        $sessionKey = $this->normalizeKey($sessionId);
        $path = $this->pathFor($sessionKey);

        if (!is_dir($this->storageDir) && !mkdir($concurrentDirectory = $this->storageDir, 0777, true) && !is_dir($concurrentDirectory)) {
            throw new \RuntimeException("Unable to create runtime context directory {$this->storageDir}.");
        }

        file_put_contents($path, json_encode($context, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return $path;
    }

    public function get(string|Uuid $sessionId): ?array
    {
        $path = $this->pathFor($this->normalizeKey($sessionId));

        if (!is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    public function forget(string|Uuid $sessionId): void
    {
        $path = $this->pathFor($this->normalizeKey($sessionId));

        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function pathForSession(string|Uuid $sessionId): string
    {
        return $this->pathFor($this->normalizeKey($sessionId));
    }

    private function pathFor(string $sessionKey): string
    {
        return $this->storageDir . '/' . $sessionKey . '.json';
    }

    private function normalizeKey(string|Uuid $sessionId): string
    {
        return $sessionId instanceof Uuid ? $sessionId->toString() : $sessionId;
    }
}
