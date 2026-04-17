<?php declare(strict_types=1);

namespace App\Evaluation\Command;

use App\Entity\EvaluationRun;
use App\Evaluation\EvaluationHarness;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'masdr3a:evaluate',
    description: 'Runs Chapter 4 evaluation experiments and persists their results.'
)]
final class EvaluateCommand extends Command
{
    public function __construct(
        private readonly EvaluationHarness $evaluationHarness,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('experiment', null, InputOption::VALUE_REQUIRED, 'Experiment type.', 'baseline')
            ->addOption('workflow', null, InputOption::VALUE_REQUIRED, 'Workflow to execute.', 'all')
            ->addOption('runs', null, InputOption::VALUE_REQUIRED, 'Number of executions to perform.')
            ->addOption('supervisor-model', null, InputOption::VALUE_REQUIRED, 'Override supervisor model.')
            ->addOption('worker-model', null, InputOption::VALUE_REQUIRED, 'Override worker model.')
            ->addOption('swap-supervisor-model', null, InputOption::VALUE_REQUIRED, 'Swap supervisor model.')
            ->addOption('swap-worker-model', null, InputOption::VALUE_REQUIRED, 'Swap worker model.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $experiment = (string) $input->getOption('experiment');
        $workflow = (string) $input->getOption('workflow');
        $runs = $input->getOption('runs');
        $runs = $runs !== null ? (int) $runs : $this->defaultRunsForExperiment($experiment);
        $supervisorModel = $input->getOption('supervisor-model');
        $workerModel = $input->getOption('worker-model');
        $swapSupervisorModel = $input->getOption('swap-supervisor-model');
        $swapWorkerModel = $input->getOption('swap-worker-model');

        if ($experiment === 'model-swap' && (!$swapSupervisorModel || !$swapWorkerModel)) {
            $io->error('Model-swap experiments require both --swap-supervisor-model and --swap-worker-model.');
            return Command::INVALID;
        }

        if (in_array($experiment, ['failure-modes', 'rollback-comparison'], true) && !in_array($workflow, ['invoice_pdf_rollback', 'all'], true)) {
            $io->error('rollback-comparison only supports the invoice_pdf_rollback workflow.');
            return Command::INVALID;
        }

        try {
            $run = $this->evaluationHarness->run(
                experiment: $experiment,
                workflow: $workflow,
                runs: $runs,
                supervisorModel: is_string($supervisorModel) ? $supervisorModel : null,
                workerModel: is_string($workerModel) ? $workerModel : null,
                swapSupervisorModel: is_string($swapSupervisorModel) ? $swapSupervisorModel : null,
                swapWorkerModel: is_string($swapWorkerModel) ? $swapWorkerModel : null,
            );
        } catch (\Throwable $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        $this->renderSummary($io, $run);

        return Command::SUCCESS;
    }

    private function defaultRunsForExperiment(string $experiment): int
    {
        return match ($experiment) {
            'repeatability', 'model-swap', 'rollback-comparison', 'failure-modes' => 35,
            default => 1,
        };
    }

    private function renderSummary(SymfonyStyle $io, EvaluationRun $run): void
    {
        $io->success("Evaluation run {$run->getRunId()?->toString()} completed with status {$run->getStatus()}.");

        $io->definitionList(
            ['Experiment' => $run->getExperimentType()],
            ['Workflow' => $run->getWorkflow()],
            ['Requested runs' => (string) $run->getRequestedRuns()],
            ['Completed runs' => (string) $run->getCompletedRuns()],
            ['LLM endpoint' => $run->getLlmEndpoint()],
            ['Supervisor model' => (string) $run->getSupervisorModel()],
            ['Worker model' => (string) $run->getWorkerModel()],
        );

        foreach ($run->getSummaryMetrics() as $metric => $value) {
            $metricValue = is_scalar($value) ? (string) $value : json_encode($value);
            $io->writeln("$metric: $metricValue");
        }
    }
}
