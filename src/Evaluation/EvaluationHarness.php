<?php declare(strict_types=1);

namespace App\Evaluation;

use App\Entity\EvaluationComparison;
use App\Entity\EvaluationRun;
use App\Repository\EvaluationExecutionRepository;
use App\Service\LlmRuntimeConfig;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final class EvaluationHarness
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly WorkflowRegistry $workflowRegistry,
        private readonly ScenarioExecutorInterface $scenarioExecutor,
        private readonly EvaluationExecutionRepository $executionRepository,
        private readonly MetricsAggregator $metricsAggregator,
        private readonly TerminalStateNormalizer $terminalStateNormalizer,
        private readonly LlmRuntimeConfig $llmRuntimeConfig,
    ) {}

    public function run(
        string $experiment,
        string $workflow,
        int $runs,
        ?string $supervisorModel = null,
        ?string $workerModel = null,
        ?string $swapSupervisorModel = null,
        ?string $swapWorkerModel = null
    ): EvaluationRun {
        $definitions = match ($experiment) {
            'failure-modes', 'rollback-comparison' => [$this->workflowRegistry->get('invoice_pdf_rollback')],
            default => $this->workflowRegistry->expand($workflow),
        };
        $primaryConfig = $this->resolveRuntimeConfig($supervisorModel, $workerModel);

        $run = new EvaluationRun();
        $run->setRunId(Uuid::v4())
            ->setExperimentType($experiment)
            ->setWorkflow($workflow)
            ->setStatus('RUNNING')
            ->setRequestedRuns($runs)
            ->setCompletedRuns(0)
            ->setLlmEndpoint($primaryConfig['endpoint'])
            ->setSupervisorModel($primaryConfig['supervisor_model'])
            ->setWorkerModel($primaryConfig['worker_model'])
            ->setSwapSupervisorModel($swapSupervisorModel)
            ->setSwapWorkerModel($swapWorkerModel)
            ->setInitialStateFingerprint($this->terminalStateNormalizer->fingerprint([
                'pending_tasks' => [],
                'executed_tasks' => [],
                'current_artifacts' => [],
                'is_locked' => false,
            ]))
            ->setSummaryMetrics([])
            ->setStartedAt(new \DateTimeImmutable());

        $this->entityManager->persist($run);
        $this->entityManager->flush();

        $ordinal = 1;

        try {
            foreach ($definitions as $definition) {
                for ($iteration = 0; $iteration < $runs; $iteration++) {
                    $this->scenarioExecutor->execute(
                        $run,
                        $definition,
                        $ordinal++,
                        'primary',
                        [
                            ...$primaryConfig,
                            'comparison_label' => $experiment === 'rollback-comparison' || $experiment === 'failure-modes'
                                ? 'rollback_enabled'
                                : 'primary',
                            'rollback_enabled' => true,
                        ]
                    );
                    $run->setCompletedRuns($run->getCompletedRuns() + 1);
                    $this->entityManager->flush();
                }

                if ($experiment === 'model-swap') {
                    $swapConfig = $this->resolveRuntimeConfig($swapSupervisorModel, $swapWorkerModel);

                    for ($iteration = 0; $iteration < $runs; $iteration++) {
                        $this->scenarioExecutor->execute(
                            $run,
                            $definition,
                            $ordinal++,
                            'swap',
                            [
                                ...$swapConfig,
                                'comparison_label' => 'swap',
                                'rollback_enabled' => true,
                            ]
                        );
                        $run->setCompletedRuns($run->getCompletedRuns() + 1);
                        $this->entityManager->flush();
                    }
                }

                if (in_array($experiment, ['failure-modes', 'rollback-comparison'], true)) {
                    for ($iteration = 0; $iteration < $runs; $iteration++) {
                        $this->scenarioExecutor->execute(
                            $run,
                            $definition,
                            $ordinal++,
                            'swap',
                            [
                                ...$primaryConfig,
                                'comparison_label' => 'rollback_disabled',
                                'rollback_enabled' => false,
                            ]
                        );
                        $run->setCompletedRuns($run->getCompletedRuns() + 1);
                        $this->entityManager->flush();
                    }
                }
            }

            $executions = $this->executionRepository->findByRun($run);
            $metrics = $this->metricsAggregator->aggregate($run, $executions);
            $run->setSummaryMetrics($metrics['summary'])
                ->setStatus('COMPLETED')
                ->setCompletedAt(new \DateTimeImmutable());

            foreach ($metrics['comparisons'] as $comparisonDefinition) {
                $comparison = new EvaluationComparison();
                $comparison->setEvaluationRun($run)
                    ->setComparisonType((string) $comparisonDefinition['comparison_type'])
                    ->setMetricName((string) $comparisonDefinition['metric_name'])
                    ->setMetricValue((string) $comparisonDefinition['metric_value'])
                    ->setDetails((array) $comparisonDefinition['details'])
                    ->setComparedExecutions((array) $comparisonDefinition['compared_executions']);

                $this->entityManager->persist($comparison);
            }

            $this->entityManager->flush();
        } catch (\Throwable $e) {
            $run->setStatus('FAILED')
                ->setNotes($e->getMessage())
                ->setCompletedAt(new \DateTimeImmutable());
            $this->entityManager->flush();

            throw $e;
        }

        return $run;
    }

    /**
     * @return array{endpoint: string, supervisor_model: string, worker_model: string}
     */
    private function resolveRuntimeConfig(?string $supervisorModel, ?string $workerModel): array
    {
        $defaults = $this->llmRuntimeConfig->snapshot();

        return [
            'endpoint' => $defaults['endpoint'],
            'supervisor_model' => $supervisorModel ?? $defaults['supervisor_model'],
            'worker_model' => $workerModel ?? $defaults['worker_model'],
        ];
    }
}
