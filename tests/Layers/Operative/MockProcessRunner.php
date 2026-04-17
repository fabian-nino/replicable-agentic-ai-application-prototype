<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative;

use App\Interfaces\ProcessRunnerInterface;

class MockProcessRunner implements ProcessRunnerInterface
{
    public array $writtenPayloads = [];
    public array $responseQueue = [];
    private bool $running = false;

    public function start(string $command, ?string $workingDirectory = null): void
    {
        $this->running = true;
    }

    public function isRunning(): bool
    {
        return $this->running;
    }

    public function write(string $payload): void
    {
        $this->writtenPayloads[] = json_decode($payload, true);
    }

    public function read(int $timeoutSeconds = 0): array
    {
        $response = array_shift($this->responseQueue);
        if ($response) {
            return ['stdout' => json_encode($response) . "\n", 'stderr' => ""];
        }

        return ['stdout' => "", 'stderr' => ""];
    }

    public function stop(): void
    {
        $this->running = false;
    }
}