<?php declare(strict_types=1);

namespace App\Command\Layers\Workers;

use App\Layers\Agentic\Registry\A2aCuratedRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

#[AsCommand(
    name: 'masdr3a:workers:start',
    description: 'Spins up a fleet of A2A Message Bus consumers concurrently.'
)]
class StartWorkersCommand extends Command implements SignalableCommandInterface
{
    /** @var Process[] */
    private array $processes = [];
    private SymfonyStyle $io;

    public function __construct(
        private readonly A2aCuratedRegistry $registry
    )
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->io = new SymfonyStyle($input, $output);
        $personas = $this->registry->getAvailablePersonas();

        if (empty($personas)) {
            $this->io->error('No A2A Workers registered.');
            return Command::FAILURE;
        }

        $this->io->title("Booting " . count($personas) . " Worker(s)");

        foreach (array_values($personas) as $i => $persona) {
            $process = new Process([PHP_BINARY, 'bin/console', 'messenger:consume', 'a2a_bus', '-vv']);
            $process->setTimeout(null); // Allow the worker to run infinitely

            $process->start(function ($type, $buffer) use ($output, $i) {

                $prefix = "[Worker $i] ";

                $formatted = implode("\n", array_map(function($line) use ($prefix) {
                    return $prefix . $line;
                }, explode("\n", trim($buffer))));

                $output->writeln($formatted);
            });

            $this->processes[] = $process;
            $this->io->success("Worker {$i} successfully spawned (PID: " . $process->getPid() . ")");
        }

        $this->io->note("All workers running in parallel. Press Ctrl+C to kill the fleet.");

        // Loop infinitely to maintain workers alive.
        $running = true;
        while ($running) {
            $anyRunning = false;

            foreach ($this->processes as $i => $process) {
                if ($process->isRunning()) {
                    $anyRunning = true;
                } else {
                    $workerId = $i + 1;
                    $this->io->warning("Worker {$workerId} unexpectedly died.");
                }
            }

            if (!$anyRunning) {
                $running = false;
                $this->io->error("All workers have died. Shutting down Fleet Manager.");
            }

            usleep(200000);
        }

        return Command::SUCCESS;
    }

    /**
     * Intercept Ctrl+C (SIGINT) and SIGTERM so we don't leave zombie processes running in the background!
     */
    public function getSubscribedSignals(): array
    {
        return [\SIGINT, \SIGTERM];
    }

    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        $this->io->error("Shutdown signal received. Killing worker fleet...");

        foreach ($this->processes as $process) {
            if ($process->isRunning()) {
                $process->stop(3, \SIGINT);
            }
        }

        return false;
    }
}
