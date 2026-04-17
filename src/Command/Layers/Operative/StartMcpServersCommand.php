<?php declare(strict_types=1);

namespace App\Command\Layers\Operative;

use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Layers\Saga\SagaLogEventLabels;
use Mcp\Server;
use Mcp\Server\Transport\StdioTransport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;

#[AsCommand(
    name: 'masdr3a:operative:run',
    description: 'Run the MCP server',
)]
class StartMcpServersCommand extends Command
{
    public function __construct(
        private readonly KernelInterface $kernel,
        private readonly SagaExecutionCoordinatorInterface $sec
    )
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errOutput = $output instanceof ConsoleOutputInterface
            ? $output->getErrorOutput()
            : $output;

        $io = new SymfonyStyle($input, $errOutput);

        $operativeDir = $this->kernel->getProjectDir().'/src/Layers/Operative';

        $this->safeWriteToShadowLog(
            sagaEvent: SagaLogEventLabels::MCP_EXECUTION,
            message: 'Starting the calculator capabilities server',
        );

        $server = Server::builder()
            ->setServerInfo('Server', '1.0.0')
            ->setDiscovery($operativeDir, ['.'])
            ->build();

        $transport = new StdioTransport();

        $server->run($transport);

        $this->safeWriteToShadowLog(
            sagaEvent: SagaLogEventLabels::MCP_EXECUTION,
            message: 'Started',
        );

        return Command::SUCCESS;
    }

    private function safeWriteToShadowLog(SagaLogEventLabels $sagaEvent, string $message): void
    {
        try {
            $this->sec->writeToShadowLog(
                sagaEvent: $sagaEvent,
                message: $message,
            );
        } catch (\Throwable) {
            // Some operative integration tests run against fixture databases that do not
            // include the orchestration tables. Server startup should still proceed.
        }
    }
}