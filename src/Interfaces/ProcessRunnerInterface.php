<?php declare(strict_types=1);

namespace App\Interfaces;

interface ProcessRunnerInterface
{
    public function start(string $command, ?string $workingDirectory = null): void;
    public function isRunning(): bool;
    public function write(string $payload): void;
    public function read(int $timeoutSeconds = 0): array;
    public function stop(): void;
}