<?php declare(strict_types=1);

namespace App\Service;

use App\Interfaces\ClientInterface;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Layers\Agentic\Registry\A2aCuratedRegistry;
use App\Layers\Saga\SagaLogEventLabels;
use App\Registry\McpClientRegistry;
use Exception;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

class SystemInit
{
    /** @var ClientInterface[] */
    private array $mcpClients;

    private bool $running = true;

    /** @var Process[] */
    private array $processes = [];

    private SymfonyStyle $io;

    public function __destruct()
    {
        $this->shutdown();
    }

    public function __construct(
        private readonly SagaExecutionCoordinatorInterface $sec,
        private readonly A2aCuratedRegistry $registry,
        private readonly McpClientRegistry $mcpClientRegistry
    )
    {
        $this->mcpClients = $this->mcpClientRegistry->getClients();
    }

    public function boot(SymfonyStyle $io): void
    {
        $this->io = $io;

        $this->log('Init');

        $this->log('1. Registering Agents');

        $cards = $this->registry->getAllCards();

        if (empty($cards)) {
            throw new Exception('No agents found in the registry.');
        }

        foreach ($cards as $persona => $card) {
            $this->sec->registerAgentCard(
                identity: $card->name ?? $persona,
                endpoint: $card->routingClass ?? 'Unknown',
                skills: $card->skills ['skills'] ?? [],
            );

            $this->log(" - Registered Persona: $persona");
        }

        $this->log("2. Booting MCP Clients");

        foreach ($this->mcpClients as $client) {
            $clientClass = (new \ReflectionClass($client))->getShortName();

            $this->log(" - Client: $clientClass");

            $client->connect();
        }

        $this->log("Booting Worker(s)");

        for ($i = 1; $i <= count($cards); $i++) {
            $process = new Process([PHP_BINARY, 'bin/console', 'messenger:consume', 'a2a_bus', '-vv']);
            $process->setTimeout(null); // Allow the worker to run infinitely

            $process->start(function ($type, $buffer) use ($i) {

                $prefix = "[Worker $i] ";

                $formatted = implode("\n", array_map(function($line) use ($prefix) {
                    return $prefix . $line;
                }, explode("\n", trim($buffer))));

                $this->log($formatted);
            });

            $this->processes[] = $process;
            $this->log("Worker {$i} successfully spawned (PID: " . $process->getPid() . ")");
        }

        $this->log("All workers running in parallel. Press Ctrl+C to kill the fleet.");

        while ($this->running) {
            foreach ($this->mcpClients as $client) {
                $client->waitForResponse();
            }

            $anyRunning = false;

            foreach ($this->processes as $i => $process) {
                if ($process->isRunning()) {
                    $anyRunning = true;
                } else {
                    $workerId = $i + 1;
                    $this->log("Worker {$workerId} unexpectedly died.");
                }
            }

            if (!$anyRunning) {
                $this->running = false;
                $this->log("All workers have died. Shutting down Fleet Manager.");
            }

            usleep(100000);
        }
    }

    public function shutdown(): void
    {
        $this->running = false;

        $this->log('Shutting down');

        foreach ($this->mcpClients as $client) {
            $client->disconnect();
        }

        foreach ($this->processes as $process) {
            if ($process->isRunning()) {
                $process->stop(3, \SIGINT);
            }
        }

        $this->log('Offline.');
    }

    private function log(string $message): void
    {
        $this->io->info($message);

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::SYSTEM_BOOT,
            message: $message
        );
    }
}
