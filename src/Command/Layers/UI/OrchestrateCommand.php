<?php declare(strict_types=1);

namespace App\Command\Layers\UI;

use App\Exceptions\CriticalException;
use App\Exceptions\HaltException;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Layers\Executive\SupervisorAgent;
use App\Layers\Executive\TaskStatus;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Uid\Uuid;

#[AsCommand(
    name: 'masdr3a:orchestrate',
    description: 'Delegates a task to the A2A Message Bus.'
)]
class OrchestrateCommand extends Command
{
    private string $completedMessage;

    public function __construct(
        private readonly SupervisorAgent $supervisor,
        private readonly SagaExecutionCoordinatorInterface $sec
    ) {
        parent::__construct();
    }

    public function configure(): void
    {
        $this->addArgument(
            'objective',
            InputArgument::OPTIONAL,
            'The objective to be orchestrated.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('MASDR3A: Orchestrator Node');

        $io->note('This is the orchestrator node. It is responsible for orchestrating the execution of tasks.');
        $io->note('It will delegate the task to the Supervisor, which will then delegate the task to the A2A Message Bus.');
        $io->note('The Supervisor will also handle the task execution and reporting back to the orchestrator.');

        try {
            $prompt = $input->getArgument('objective');
            if (empty($prompt)) {
                $prompt = $io->ask('Enter your goal:');
            }

            $io->text("Objective: {$prompt}");

            $io->text("Submitting Objective to Supervisor");

            $taskId = $this->supervisor->orchestrate($prompt);


            if ($taskId === 'failed') {
                throw new CriticalException("UI", "Supervisor failed to delegate the task.");
            }

            $io->success("Task [{$taskId}] successfully delegated.");

            $lastPlanStatus = null;

            while(true) {
                $sessionId = $taskId instanceof Uuid ? $taskId : Uuid::fromString($taskId);
                $item = $this->sec->getCache($taskId);

                // if ($item->isHit()) {
                if ($this->sec->getCacheIsHit($item)) {
                    $planState = $this->sec->getCacheItem($item);
                    $isComplete = true;
                    $hasFailed = false;
                    $isRunning = false;
                    $currentPlanStatus = md5(json_encode($planState));

                    if ($currentPlanStatus !== $lastPlanStatus) {
                        $this->renderPlanTable($output, $planState);
                        $lastPlanStatus = $currentPlanStatus;
                    }

                    foreach ($planState['tasks'] as $task) {
                        if ($task->status === TaskStatus::FAILED) {
                            $hasFailed = true;
                        }
                        if ($task->status === TaskStatus::RUNNING) {
                            $isRunning = true;
                        }
                        if ($task->status !== TaskStatus::COMPLETED && $task->status !== TaskStatus::SUCCESS && $task->status !== TaskStatus::FAILED) {
                            $isComplete = false;
                            break;
                        }
                    }

                    if ($isComplete && !empty($planState['tasks'])) {
                        if ($hasFailed) {
                            $io->error("Plan [{$taskId}] finished with errors.");
                        } else {
                            $io->success("Plan [{$taskId}] successfully completed all tasks");

                            foreach ($planState['tasks'] as $task) {
                                if (!empty($task->artifact)) {
                                    $io->section("Artifact from " . $task->persona);
                                    $io->text($task->artifact);
                                }
                            }
                        }
                        break;
                    }

                    if ($hasFailed && !$isRunning) {
                        $io->error("Plan [{$taskId}] finished with errors.");
                    }
                }

                usleep(500000);
            }

        } catch (\Exception $e) {
            $this->sec->catchError(new HaltException("Orchestrate Command", $e->getMessage()));
            $io->error("An error occurred: " . $e->getMessage());
            $io->text($e->getTraceAsString());
        }

        return Command::SUCCESS;
    }

    private function renderPlanTable(OutputInterface $output, array $planState): void
    {
        $table = new Table($output);
        $table->setHeaders(['Task ID', 'Persona', 'Status', 'Artifact']);
        foreach ($planState['tasks'] as $task) {
            $table->addRow([
                $task->step_id,
                $task->persona,
                $task->status->value ?? 'N/A',
                $task->artifact ?? 'N/A'
            ]);
        }
        $table->render();
    }
}