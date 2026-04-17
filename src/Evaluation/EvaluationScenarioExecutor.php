<?php declare(strict_types=1);

namespace App\Evaluation;

use App\Entity\CompensationJournalEntry;
use App\Entity\EvaluationExecution;
use App\Entity\EvaluationRun;
use App\Entity\GlobalState;
use App\Entity\UserGoal;
use App\Evaluation\Runtime\OrchestrationRuntimeManager;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\RuntimeContextStoreInterface;
use App\Layers\Operative\QuickBooksDatabaseConnector;
use App\Layers\Executive\SupervisorAgent;
use App\Service\LlmRuntimeConfig;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

final class EvaluationScenarioExecutor implements ScenarioExecutorInterface
{
    public function __construct(
        private readonly SupervisorAgent $supervisorAgent,
        private readonly SagaExecutionCoordinatorInterface $sec,
        private readonly EntityManagerInterface $entityManager,
        private readonly LlmRuntimeConfig $llmRuntimeConfig,
        private readonly TerminalStateNormalizer $terminalStateNormalizer,
        private readonly OrchestrationRuntimeManager $runtimeManager,
        private readonly EvaluationWorkflowProfileFactory $workflowProfileFactory,
        private readonly WorkflowRubricEvaluator $workflowRubricEvaluator,
        private readonly EmailLogParser $emailLogParser,
        private readonly ReviewPackageExporter $reviewPackageExporter,
        private readonly RuntimeContextStoreInterface $runtimeContextStore,
    ) {}

    /**
     * @param array{endpoint: string, supervisor_model: string, worker_model: string, rollback_enabled?: bool, comparison_label?: string} $runtimeConfig
     */
    public function execute(
        EvaluationRun $run,
        WorkflowDefinition $workflow,
        int $ordinal,
        string $modelSlot,
        array $runtimeConfig,
        int $timeoutSeconds = 180
    ): EvaluationExecution {
        $execution = new EvaluationExecution();
        $execution->setExecutionId(Uuid::v4())
            ->setEvaluationRun($run)
            ->setOrdinalPosition($ordinal)
            ->setModelSlot($modelSlot)
            ->setWorkflow($workflow->name)
            ->setObjective($workflow->objective)
            ->setExecutionStatus('PENDING')
            ->setStartedAt(new \DateTimeImmutable());

        $executionOptions = [
            'rollback_enabled' => (bool) ($runtimeConfig['rollback_enabled'] ?? true),
            'comparison_label' => (string) ($runtimeConfig['comparison_label'] ?? $modelSlot),
        ];
        $profile = $this->workflowProfileFactory->create($workflow, $execution, $executionOptions);
        $timeoutSeconds = (int) ($profile['timeout_seconds'] ?? $timeoutSeconds);

        $execution->setObjective((string) $profile['objective']);

        $this->entityManager->persist($execution);
        $this->entityManager->flush();

        $startedAt = microtime(true);
        $sessionId = null;

        try {
            $this->llmRuntimeConfig->applyOverrides(
                endpoint: $runtimeConfig['endpoint'],
                supervisorModel: $runtimeConfig['supervisor_model'],
                workerModel: $runtimeConfig['worker_model']
            );

            $runtimeEnv = $this->buildRuntimeEnvironment($runtimeConfig);
            $this->runtimeManager->ensureStarted($runtimeEnv);
            $this->prepareWorkflowEnvironment($workflow, $profile);

            $beforeLogId = $this->getLatestShadowLogId();
            $sessionId = $this->supervisorAgent->orchestrate((string) $profile['objective'], (array) $profile['runtime_context']);

            if (!$sessionId instanceof Uuid) {
                throw new \RuntimeException('Supervisor did not return a valid session identifier.');
            }

            $execution->setSessionId($sessionId);
            $this->entityManager->flush();

            $waitResult = $this->waitForPlanOutcome($sessionId, $timeoutSeconds);

            /** @var UserGoal|null $goal */
            $goal = $this->entityManager->getRepository(UserGoal::class)->findOneBy(['goalId' => $sessionId]);
            /** @var GlobalState|null $state */
            $state = $this->entityManager->getRepository(GlobalState::class)->findOneBy(['sessionId' => $sessionId]);

            if ($goal instanceof UserGoal) {
                $this->entityManager->refresh($goal);
            }

            if ($state instanceof GlobalState) {
                $this->entityManager->refresh($state);
            }

            $afterLogId = $this->getLatestShadowLogId();
            $shadowLogs = $this->fetchShadowLogEntries($beforeLogId, $afterLogId);
            $shadowLogCount = count($shadowLogs);
            $emailLog = $this->runtimeManager->readEmailLog();
            $emails = $this->emailLogParser->parse($emailLog);
            $compensationEntries = $sessionId instanceof Uuid ? $this->fetchCompensationEntries($sessionId) : [];
            $invoiceRecord = $workflow->name === 'invoice_pdf_rollback'
                ? $this->fetchInvoiceRecord((string) (($profile['expected']['invoice']['txn_id'] ?? null) ?: ''))
                : null;

            $terminalState = $this->terminalStateNormalizer->normalizeTerminalState([
                'user_goal_status' => $goal?->getCurrentStatus(),
                'pending_tasks' => $state?->getPendingTasks() ?? [],
                'executed_tasks' => $state?->getExecutedTasks() ?? [],
                'current_artifacts' => $state?->getCurrentArtifacts() ?? [],
                'is_locked' => $state?->getIsLocked() ?? false,
                'plan_tasks' => $waitResult['plan_tasks'],
                'shadow_log' => [
                    'count' => $shadowLogCount,
                    'first_id' => $shadowLogCount > 0 ? $beforeLogId + 1 : null,
                    'last_id' => $afterLogId > 0 ? $afterLogId : null,
                ],
            ]);

            $analysis = $this->workflowRubricEvaluator->evaluate(
                workflow: $workflow->name,
                executionStatus: $waitResult['status'],
                profile: $profile,
                terminalState: $terminalState,
                shadowLogs: $shadowLogs,
                emails: $emails,
                compensationEntries: $compensationEntries,
                invoiceRecord: $invoiceRecord,
            );

            $runtimeMs = (int) round((microtime(true) - $startedAt) * 1000);
            $artifactSummary = $this->terminalStateNormalizer->normalizeArtifactSummary([
                'count' => count($terminalState['current_artifacts']),
                'artifacts' => $terminalState['current_artifacts'],
                'emails' => $emails,
                'email_log_excerpt' => $emailLog,
                'compensation_entries' => $compensationEntries,
                'rollback_triggered' => $analysis['rollback'],
                'evaluation' => $analysis['evaluation'],
                'execution_meta' => [
                    'comparison_label' => $executionOptions['comparison_label'],
                    'rollback_enabled' => $executionOptions['rollback_enabled'],
                    'runtime_ms' => $runtimeMs,
                    'timeout_flag' => $waitResult['status'] === 'TIMED_OUT',
                ],
            ]);

            $artifactSignal = $this->terminalStateNormalizer->normalizeArtifactSummary([
                'artifacts' => $terminalState['current_artifacts'],
                'emails' => array_map(
                    static fn (array $email): array => [
                        'to' => $email['to'],
                        'subject' => $email['subject'],
                        'body' => $email['body'],
                    ],
                    $emails
                ),
                'compensation_statuses' => array_map(
                    static fn (array $entry): string => (string) ($entry['compensation_status'] ?? ''),
                    $compensationEntries
                ),
                'rollback_triggered' => $analysis['rollback'],
            ]);

            $execution->setExecutionStatus($waitResult['status'])
                ->setUserGoalStatus($goal?->getCurrentStatus())
                ->setTerminalState($terminalState)
                ->setTerminalStateFingerprint($this->terminalStateNormalizer->fingerprint($terminalState))
                ->setArtifactSummary($artifactSummary)
                ->setArtifactFingerprint($this->terminalStateNormalizer->fingerprint($artifactSignal))
                ->setShadowLogCount($shadowLogCount)
                ->setRollbackTriggered($analysis['rollback'])
                ->setSchemaConformant($analysis['schema'])
                ->setSemanticConformant($analysis['semantic'])
                ->setCompletedAt(new \DateTimeImmutable());

            if (!$analysis['success'] && $waitResult['status'] !== 'ROLLED_BACK') {
                $execution->setFailureReason($waitResult['failure_reason']);
            }

            $this->entityManager->flush();

            $manifest = [
                'run_id' => $run->getRunId()?->toString(),
                'execution_id' => $execution->getExecutionId()?->toString(),
                'workflow' => $workflow->name,
                'condition' => $executionOptions['comparison_label'],
                'timestamp' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                'prompt_hash' => hash('sha256', (string) $profile['objective']),
                'llm_endpoint' => $runtimeConfig['endpoint'],
                'supervisor_model' => $runtimeConfig['supervisor_model'],
                'worker_model' => $runtimeConfig['worker_model'],
                'runtime_policy_path' => $sessionId instanceof Uuid ? $this->runtimeContextStore->pathForSession($sessionId) : null,
                'final_workflow_status' => $execution->getExecutionStatus(),
                'timeout_flag' => $artifactSummary['execution_meta']['timeout_flag'] ?? false,
                'runtime_ms' => $runtimeMs,
            ];

            $reviewPackagePath = $this->reviewPackageExporter->export(
                run: $run,
                execution: $execution,
                manifest: $manifest,
                runtimeContext: (array) $profile['runtime_context'],
                terminalState: $terminalState,
                artifactSummary: $artifactSummary,
                shadowLogs: $shadowLogs,
                emails: $emails,
                compensationEntries: $compensationEntries,
                fixturePaths: (array) ($profile['fixture_paths'] ?? []),
            );

            $artifactSummary['review_package_path'] = $reviewPackagePath;
            $execution->setArtifactSummary($artifactSummary);
            $this->entityManager->flush();
        } catch (\Throwable $e) {
            $execution->setExecutionStatus('FAILED')
                ->setFailureReason($e->getMessage())
                ->setCompletedAt(new \DateTimeImmutable());
            $this->entityManager->flush();
        } finally {
            if ($sessionId instanceof Uuid) {
                $this->runtimeContextStore->forget($sessionId);
                $this->sec->clearCacheItem($sessionId);
            }

            $this->llmRuntimeConfig->clearOverrides();
        }

        return $execution;
    }

    /**
     * @param array{endpoint: string, supervisor_model: string, worker_model: string} $runtimeConfig
     * @return array<string, string>
     */
    private function buildRuntimeEnvironment(array $runtimeConfig): array
    {
        $databaseUrl = (string) ($_ENV['DATABASE_URL'] ?? $_SERVER['DATABASE_URL'] ?? getenv('DATABASE_URL'));
        $defaultUri = (string) ($_ENV['DEFAULT_URI'] ?? $_SERVER['DEFAULT_URI'] ?? 'http://127.0.0.1:8000');

        return [
            'APP_ENV' => (string) ($_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? 'dev'),
            'APP_DEBUG' => (string) ($_ENV['APP_DEBUG'] ?? $_SERVER['APP_DEBUG'] ?? '1'),
            'DATABASE_URL' => $databaseUrl,
            'DEFAULT_URI' => $defaultUri,
            'PATH' => (string) getenv('PATH'),
            'LLM_ENDPOINT' => $runtimeConfig['endpoint'],
            'SUPERVISOR_MODEL' => $runtimeConfig['supervisor_model'],
            'WORKER_MODEL' => $runtimeConfig['worker_model'],
        ];
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function prepareWorkflowEnvironment(WorkflowDefinition $workflow, array $profile): void
    {
        $this->runtimeManager->resetEmailLog();

        if ($workflow->name !== 'invoice_pdf_rollback') {
            return;
        }

        $txnId = (string) ($profile['expected']['invoice']['txn_id'] ?? '');
        if ($txnId === '') {
            return;
        }

        $pdo = QuickBooksDatabaseConnector::connect();

        $delete = $pdo->prepare('DELETE FROM qb_example_invoice WHERE TxnID = :txn_id');
        $delete->execute(['txn_id' => $txnId]);

        $verify = $pdo->prepare('SELECT COUNT(*) FROM qb_example_invoice WHERE TxnID = :txn_id');
        $verify->execute(['txn_id' => $txnId]);
        $remaining = (int) $verify->fetchColumn();

        if ($remaining !== 0) {
            throw new \RuntimeException("Invoice fixture preflight failed: qb_example_invoice still contains TxnID $txnId after cleanup.");
        }
    }

    /**
     * @return array{status: string, plan_tasks: array<int, array<string, mixed>>, failure_reason: string|null}
     */
    private function waitForPlanOutcome(Uuid $sessionId, int $timeoutSeconds): array
    {
        $deadline = microtime(true) + $timeoutSeconds;

        /** @var UserGoal|null $goal */
        $goal = $this->entityManager->getRepository(UserGoal::class)->findOneBy(['goalId' => $sessionId]);
        /** @var GlobalState|null $state */
        $state = $this->entityManager->getRepository(GlobalState::class)->findOneBy(['sessionId' => $sessionId]);
        while (microtime(true) < $deadline) {
            $this->entityManager->refresh($goal);
            $this->entityManager->refresh($state);

            /** @var UserGoal|null $goal */
            $goal = $this->entityManager->getRepository(UserGoal::class)->findOneBy(['goalId' => $sessionId]);
            /** @var GlobalState|null $state */
            $state = $this->entityManager->getRepository(GlobalState::class)->findOneBy(['sessionId' => $sessionId]);

            if ($goal?->getCurrentStatus() === 'ROLLED_BACK') {
                return [
                    'status' => 'ROLLED_BACK',
                    'plan_tasks' => $this->collectPlanTasks($sessionId),
                    'failure_reason' => $state ? 'Session rolled back.' : null,
                ];
            }

            if ($goal?->getCurrentStatus() === 'COMPLETED') {
                return [
                    'status' => 'COMPLETED',
                    'plan_tasks' => $this->collectPlanTasks($sessionId),
                    'failure_reason' => null,
                ];
            }

            if (in_array($goal?->getCurrentStatus(), ['FAILED', 'ROLLBACK_FAILED'], true)) {
                return [
                    'status' => 'FAILED',
                    'plan_tasks' => $this->collectPlanTasks($sessionId),
                    'failure_reason' => 'Goal reached a failed terminal state.',
                ];
            }

            $cacheItem = $this->sec->getCache($sessionId);
            if ($this->sec->getCacheIsHit($cacheItem)) {
                $planState = $this->sec->getCacheItem($cacheItem);
                $tasks = [];
                $allDone = true;
                $hasFailure = false;
                $hasRunning = false;

                foreach (($planState['tasks'] ?? []) as $task) {
                    $normalizedTask = $this->normalizePlanTask($task);
                    $tasks[] = $normalizedTask;
                    $status = (string) ($normalizedTask['status'] ?? '');

                    if ($status === 'FAILED') {
                        $hasFailure = true;
                    }

                    if ($status === 'RUNNING') {
                        $hasRunning = true;
                    }

                    if (!in_array($status, ['SUCCESS', 'COMPLETED', 'FAILED'], true)) {
                        $allDone = false;
                    }
                }

                if ($allDone && $tasks !== []) {
                    return [
                        'status' => $hasFailure ? 'FAILED' : 'COMPLETED',
                        'plan_tasks' => $tasks,
                        'failure_reason' => $hasFailure ? 'One or more tasks failed.' : null,
                    ];
                }

                if ($hasFailure && !$hasRunning) {
                    return [
                        'status' => 'FAILED',
                        'plan_tasks' => $tasks,
                        'failure_reason' => 'One or more tasks failed.',
                    ];
                }
            }

            usleep(500000);
        }

        return [
            'status' => 'TIMED_OUT',
            'plan_tasks' => $this->collectPlanTasks($sessionId),
            'failure_reason' => 'Timed out waiting for terminal state.',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function collectPlanTasks(Uuid $sessionId): array
    {
        $cacheItem = $this->sec->getCache($sessionId);
        if (!$this->sec->getCacheIsHit($cacheItem)) {
            return [];
        }

        $planState = $this->sec->getCacheItem($cacheItem);
        $tasks = [];
        foreach (($planState['tasks'] ?? []) as $task) {
            $tasks[] = $this->normalizePlanTask($task);
        }

        return $tasks;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizePlanTask(mixed $task): array
    {
        if ($task instanceof \App\Layers\Executive\Task) {
            return $task->toArray();
        }

        if (is_array($task)) {
            if (isset($task['status']) && $task['status'] instanceof \BackedEnum) {
                $task['status'] = $task['status']->value;
            }

            return $task;
        }

        if (is_object($task)) {
            $task = get_object_vars($task);
            if (isset($task['status']) && $task['status'] instanceof \BackedEnum) {
                $task['status'] = $task['status']->value;
            }

            return $task;
        }

        return ['status' => null, 'artifact' => null];
    }

    private function getLatestShadowLogId(): int
    {
        try {
            $value = $this->entityManager->getConnection()->fetchOne('SELECT MAX(id) FROM shadow_log_entry');
        } catch (Exception) {
            return 0;
        }

        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchShadowLogEntries(int $beforeLogId, int $afterLogId): array
    {
        if ($afterLogId <= $beforeLogId) {
            return [];
        }

        try {
            $rows = $this->entityManager->getConnection()->fetchAllAssociative(
                'SELECT id, entry_id, timestamp, prompt_payload, tool_call_json, rag_context, transition, message, saga_event
                 FROM shadow_log_entry
                 WHERE id > :before_id AND id <= :after_id
                 ORDER BY id ASC',
                [
                    'before_id' => $beforeLogId,
                    'after_id' => $afterLogId,
                ]
            );
        } catch (Exception) {
            return [];
        }

        return array_map(static function (array $row): array {
            $toolCallJson = json_decode((string) ($row['tool_call_json'] ?? '[]'), true);
            $entryId = $row['entry_id'] ?? '';

            if (is_string($entryId) && strlen($entryId) === 16) {
                try {
                    $entryId = Uuid::fromBinary($entryId)->toRfc4122();
                } catch (\Throwable) {
                    $entryId = bin2hex($entryId);
                }
            }

            return [
                'id' => (int) ($row['id'] ?? 0),
                'entry_id' => (string) $entryId,
                'timestamp' => (string) ($row['timestamp'] ?? ''),
                'prompt_payload' => (string) ($row['prompt_payload'] ?? ''),
                'tool_call_json' => is_array($toolCallJson) ? $toolCallJson : [],
                'rag_context' => $row['rag_context'] ?? null,
                'transition' => (string) ($row['transition'] ?? ''),
                'message' => (string) ($row['message'] ?? ''),
                'saga_event' => (string) ($row['saga_event'] ?? ''),
            ];
        }, $rows);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchCompensationEntries(Uuid $sessionId): array
    {
        /** @var CompensationJournalEntry[] $entries */
        $entries = $this->entityManager->getRepository(CompensationJournalEntry::class)->findBy(['sessionId' => $sessionId]);

        return array_map(static function (CompensationJournalEntry $entry): array {
            return [
                'id' => $entry->getId(),
                'session_id' => $entry->getSessionId()?->toString(),
                'step_id' => $entry->getStepId(),
                'target_system' => $entry->getTargetSystem(),
                'action_type' => $entry->getActionType(),
                'compensator_tool' => $entry->getCompensatorTool(),
                'compensator_payload' => $entry->getCompensatorPayload(),
                'metadata' => $entry->getMetadata(),
                'compensation_status' => $entry->getCompensationStatus(),
                'created_at' => $entry->getCreatedAt()?->format(\DateTimeInterface::ATOM),
                'compensated_at' => $entry->getCompensatedAt()?->format(\DateTimeInterface::ATOM),
                'failure_reason' => $entry->getFailureReason(),
            ];
        }, $entries);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchInvoiceRecord(string $txnId): ?array
    {
        if ($txnId === '') {
            return null;
        }

        try {
            $row = $this->entityManager->getConnection()->fetchAssociative(
                'SELECT * FROM qb_example_invoice WHERE TxnID = :txn_id LIMIT 1',
                ['txn_id' => $txnId]
            );
        } catch (Exception) {
            return null;
        }

        return is_array($row) ? $row : null;
    }
}
