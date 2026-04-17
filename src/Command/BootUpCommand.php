<?php declare(strict_types=1);

namespace App\Command;

use App\Exceptions\CriticalException;
use App\Service\SystemInit;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[AsCommand(
    name: 'system:boot',
    description: 'Boot up the system',
)]
class BootUpCommand extends Command implements SignalableCommandInterface
{
    private SymfonyStyle $io;

    public function __construct(
        private readonly SystemInit               $systemBootloader,
        private readonly EventDispatcherInterface $dispatcher,
    )
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->io = new SymfonyStyle($input, $output);

        try {
            $this->systemBootloader->boot($this->io);
        } catch (\Exception $e) {
            $error = new CriticalException("BootUp", $e->getMessage());
            $this->dispatcher->dispatch($error);
            $this->io->error("CRITICAL SYSTEM FAILURE: " . $e->getMessage());
            $this->systemBootloader->shutdown();
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    public function getSubscribedSignals(): array
    {
        return [\SIGINT, \SIGTERM];
    }

    public function handleSignal(int $signal, false|int $previousExitCode = 0): int|false
    {
        if (isset($this->io)) {
            $this->systemBootloader->shutdown($this->io);
        }

        return false;
    }
}