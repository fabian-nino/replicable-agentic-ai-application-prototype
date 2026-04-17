<?php declare(strict_types=1);

namespace App\Layers\Saga;

use App\Entity\AgentCard;
use App\Entity\CompensationJournalEntry;
use App\Entity\GlobalState;
use App\Entity\RegisteredClients;
use App\Entity\ShadowLogEntry;
use App\Entity\UserGoal;
use App\Interfaces\ClientInterface;
use App\Interfaces\Masdr3aErrorInterface;
use App\Interfaces\RuntimeContextStoreInterface;
use App\Interfaces\RuntimeValidationPolicyEvaluatorInterface;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Layers\Operative\Event\McpResponseEvent;
use App\Registry\McpClientRegistry;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Cache\CacheInterface;

class SagaExecutionCoordinator implements SagaExecutionCoordinatorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CacheInterface $cache,
        private readonly McpClientRegistry $mcpClientRegistry,
        private readonly RuntimeContextStoreInterface $runtimeContextStore,
        private readonly RuntimeValidationPolicyEvaluatorInterface $runtimeValidationPolicyEvaluator,
    ) {}

    public function startSession(Uuid $sessionId, string $description, string $initiator = "HUMAN"): void
    {
        $goal = new UserGoal();
        $goal->setGoalId($sessionId)
            ->setDescription($description)
            ->setInitiator($initiator)
            ->setCurrentStatus('PROCESSING')
        ;

        $state = new GlobalState();
        $state->setSessionId($sessionId)
            ->setPendingTasks([])
            ->setExecutedTasks([])
            ->setCurrentArtifacts([])
            ->setIsLocked(false)
        ;

        $this->entityManager->persist($goal);
        $this->entityManager->persist($state);
        $this->entityManager->flush();

        $this->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::INIT,
            transition: "SESSION_STARTED::{$sessionId}"
        );
    }

    public function completeSession(Uuid $sessionId): void
    {
        /** @var UserGoal|null $goal */
        $goal = $this->entityManager->getRepository(UserGoal::class)->findOneBy(['goalId' => $sessionId]);
        /** @var GlobalState|null $state */
        $state = $this->entityManager->getRepository(GlobalState::class)->findOneBy(['sessionId' => $sessionId]);

        if ($goal) {
            $goal->setCurrentStatus('COMPLETED');
        }

        if ($state) {
            $state->setIsLocked(true)
                ->setPendingTasks([]);
        }

        $this->entityManager->flush();

        $this->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION_RESULT,
            transition: "SESSION_COMPLETED::{$sessionId}",
            message: 'Session reached a completed terminal state.'
        );
    }

    public function getCache(string|Uuid $sessionId)
    {
        if ($sessionId instanceof Uuid) {
            $sessionId = $sessionId->toString();
        }
        $item = $this->cache->getItem("masdr3a_plan_{$sessionId}");
        return $item;
    }

    public function getCacheIsHit(&$item)
    {
        return $item->isHit();
    }

    public function getCacheItem(&$item)
    {
        return $item->get();
    }

    public function setCacheItem(&$item, &$value)
    {
        $item->set($value);
        $this->cache->save($item);
    }

    public function clearCacheItem(string|Uuid $sessionId): void
    {
        if ($sessionId instanceof Uuid) {
            $sessionId = $sessionId->toString();
        }

        $cacheKey = "masdr3a_plan_{$sessionId}";

        if (method_exists($this->cache, 'deleteItem')) {
            $this->cache->deleteItem($cacheKey);
            return;
        }

        if (method_exists($this->cache, 'delete')) {
            $this->cache->delete($cacheKey);
            return;
        }

        $item = $this->getCache($sessionId);
        $item->set(null);
        if (method_exists($item, 'expiresAt')) {
            $item->expiresAt(new \DateTimeImmutable('-1 second'));
        }
        if (method_exists($this->cache, 'save')) {
            $this->cache->save($item);
        }
    }

    public function isSessionLocked(Uuid $sessionId): bool
    {
        /** @var GlobalState|null $state */
        $state = $this->entityManager->getRepository(GlobalState::class)->findOneBy(['sessionId' => $sessionId]);

        return $state?->getIsLocked() ?? false;
    }

    public function updateGlobalState(Uuid $sessionId, array $pendingTasks, array $executedTasks, array $artifacts): void
    {
        $state = $this->entityManager->getRepository(GlobalState::class)->findOneBy(['sessionId' => $sessionId]);

        if (!$state) {
            throw new \RuntimeException("Global state for session $sessionId not found.");
        }

        if ($state->getIsLocked()) {
            throw new \RuntimeException("Global state for session $sessionId is locked.");
        }

        $currentPending = !empty($pendingTasks) ? $pendingTasks : $state->getPendingTasks();
        $currentExecuted = $state->getExecutedTasks();
        $currentArtifacts = $state->getCurrentArtifacts();

        if (!empty($executedTasks)) {
            foreach ($executedTasks as $executedTask) {
                $currentExecuted[] = $executedTask;

                foreach ($currentPending as $key => $pendingTask) {
                    if (isset($pendingTask['step_id']) && isset($executedTask['step_id']) && $pendingTask['step_id'] === $executedTask['step_id']) {
                        unset($currentPending[$key]);
                    }
                }
            }
            $currentPending = array_values($currentPending);
        }

        // Append new artifacts
        if (!empty($artifacts)) {
            foreach ($artifacts as $artifact) {
                $currentArtifacts[] = $artifact;
            }
        }

        $state->setPendingTasks($currentPending)
            ->setExecutedTasks($currentExecuted)
            ->setCurrentArtifacts($currentArtifacts)
        ;
        $this->entityManager->flush();

        $this->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::STATE_UPDATE,
            transition: "STATE_MUTATED::{$sessionId}"
        );
    }

    public function lockSession(Uuid $sessionId): void
    {
        $state = $this->entityManager->getRepository(GlobalState::class)->findOneBy(['sessionId' => $sessionId]);

        if ($state) {
            $state->setIsLocked(true);
            $this->entityManager->flush();
            $this->clearCacheItem($sessionId);

            $this->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::LOCK,
                transition: "SESSION_LOCKED::{$sessionId}"
            );
        }

    }

    public function registerAgentCard(string $identity, string $endpoint, array $skills, ?string $template = null): void
    {
        $card = $this->entityManager->getRepository(AgentCard::class)->findOneBy(['identity' => $identity]);

        if (!$card) {
            $card = new AgentCard();
            $card->setIdentity($identity);
        }

        $card->setServiceEndpoint($endpoint)
            ->setSkills($skills)
            ->setBehaviorTemplate($template);

        $this->entityManager->persist($card);
        $this->entityManager->flush();

        $this->writeToShadowLog(
            SagaLogEventLabels::CARD_REGISTERED,
            transition: "CARD_REGISTERED::{$identity}"
        );
    }

    public function registerClient(string $clientId, array $tools): void
    {
        $registeredClients = $this->entityManager->getRepository(RegisteredClients::class)->findOneBy(['clientId' => $clientId]);

        if (empty($registeredClients)) {
            $registeredClients = new RegisteredClients();
            $registeredClients->setClientId($clientId);
        }

        $registeredClients->setTools($tools);

        $this->entityManager->persist($registeredClients);
        $this->entityManager->flush();
    }

    /** @return RegisteredClients[] */
    public function getRegisteredClients(): array
    {
        return $this->entityManager->getRepository(RegisteredClients::class)->findAll();
    }

    public function catchError(Masdr3aErrorInterface $e): void
    {
        $this->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::ERROR,
            promptPayload: "ERROR",
            message: $e->getMessage()
        );
    }

    public function recordCompensatingAction(
        Uuid $sessionId,
        string $stepId,
        string $targetSystem,
        string $actionType,
        string $compensatorTool,
        array $compensatorPayload,
        array $metadata = []
    ): void
    {
        $entry = new CompensationJournalEntry();
        $entry->setSessionId($sessionId)
            ->setStepId($stepId)
            ->setTargetSystem($targetSystem)
            ->setActionType($actionType)
            ->setCompensatorTool($compensatorTool)
            ->setCompensatorPayload($compensatorPayload)
            ->setMetadata($metadata)
            ->setCompensationStatus('PENDING')
            ->setCreatedAt(new \DateTimeImmutable())
        ;

        $this->entityManager->persist($entry);
        $this->entityManager->flush();

        $this->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::STATE_UPDATE,
            transition: "COMPENSATION_RECORDED::{$sessionId}",
            message: json_encode([
                'step_id' => $stepId,
                'target_system' => $targetSystem,
                'action_type' => $actionType,
                'compensator_tool' => $compensatorTool,
            ])
        );
    }

    public function getPendingCompensatingActions(Uuid $sessionId): array
    {
        return $this->entityManager
            ->getRepository(CompensationJournalEntry::class)
            ->findRollbackCandidates($sessionId);
    }

    public function markCompensatingActionStatus(int $entryId, string $status, ?string $failureReason = null): void
    {
        /** @var CompensationJournalEntry|null $entry */
        $entry = $this->entityManager->getRepository(CompensationJournalEntry::class)->find($entryId);

        if (!$entry) {
            return;
        }

        $entry->setCompensationStatus($status)
            ->setFailureReason($failureReason);

        if (in_array($status, ['COMPENSATED', 'ROLLED_BACK'], true)) {
            $entry->setCompensatedAt(new \DateTimeImmutable());
        }

        $this->entityManager->flush();
    }

    public function catchResponse(McpResponseEvent $e): void
    {
        $payload = json_encode($e->getPayload());
        $this->writeToShadowLog(promptPayload: "RESPONSE", message: "RESPONSE::{$payload}");
    }

    public function writeToShadowLog(
        SagaLogEventLabels $sagaEvent = SagaLogEventLabels::LOG,
        string $promptPayload = "",
        array $toolCallJson = [],
        ?string $ragContext = null,
        string $transition = "",
        string $message = ""
    ): void
    {
        echo $transition;
        $entry = new ShadowLogEntry();
        $entry->setSagaEvent($sagaEvent)
            ->setEntryId(Uuid::v4())
            ->setPromptPayload($promptPayload)
            ->setToolCallJson($toolCallJson)
            ->setRagContext($ragContext)
            ->setTransition($transition)
            ->setMessage($message)
        ;

        $this->entityManager->persist($entry);
        $this->entityManager->flush();
    }

    public function triggerCompensatingTransaction(string $reason, ?Uuid $sessionId = null): void
    {
        if (!$sessionId) {
            $this->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::FAILED,
                transition: 'ROLLBACK_TRIGGERED',
                message: $reason
            );
            return;
        }

        $runtimeContext = $this->runtimeContextStore->get($sessionId);
        $rollbackEnabled = (bool) ($runtimeContext['rollback']['enabled'] ?? true);

        if (!$rollbackEnabled) {
            $state = $this->entityManager->getRepository(GlobalState::class)->findOneBy(['sessionId' => $sessionId]);
            $goal = $this->entityManager->getRepository(UserGoal::class)->findOneBy(['goalId' => $sessionId]);
            $notificationMessage = (
                "Rollback was disabled after downstream failure for session {$sessionId->toString()}. Invoice state requires manual review."
            );

            if ($state) {
                $currentArtifacts = $state->getCurrentArtifacts();
                $currentArtifacts[] = [
                    'type' => 'rollback_disabled',
                    'reason' => $reason,
                    'session_id' => $sessionId->toString(),
                    'triggered_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                ];
                $currentArtifacts[] = [
                    'type' => 'error_notification',
                    'recipient' => 'accounting@example.com',
                    'message' => $notificationMessage,
                    'session_id' => $sessionId->toString(),
                    'triggered_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                ];

                $state->setIsLocked(true)
                    ->setCurrentArtifacts($currentArtifacts);
            }

            if ($goal) {
                $goal->setCurrentStatus('FAILED');
            }

            $this->entityManager->flush();
            $this->clearCacheItem($sessionId);

            $this->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::ERROR,
                transition: "ROLLBACK_DISABLED::{$sessionId}",
                message: $reason
            );

            return;
        }

        $state = $this->entityManager->getRepository(GlobalState::class)->findOneBy(['sessionId' => $sessionId]);
        $goal = $this->entityManager->getRepository(UserGoal::class)->findOneBy(['goalId' => $sessionId]);
        $journalEntries = $this->getPendingCompensatingActions($sessionId);
        $rollbackResults = $this->executeCompensatingActions($journalEntries);
        $rollbackSucceeded = $rollbackResults['failed'] === [];
        $notificationMessage = (
            "Rollback executed for invoice workflow session {$sessionId->toString()} after downstream failure. Review the rollback journal for details."
        );

        if ($state) {
            $currentArtifacts = $state->getCurrentArtifacts();
            $rollbackEntryIds = [];

            foreach ($journalEntries as $journalEntry) {
                $rollbackEntryIds[] = $journalEntry->getId();
            }

            $currentArtifacts[] = [
                'type' => 'rollback',
                'reason' => $reason,
                'session_id' => $sessionId->toString(),
                'triggered_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                'compensation_actions_count' => count($journalEntries),
                'compensation_action_ids' => $rollbackEntryIds,
                'rollback_execution' => $rollbackResults,
            ];
            $currentArtifacts[] = [
                'type' => 'error_notification',
                'recipient' => 'accounting@example.com',
                'message' => $notificationMessage,
                'session_id' => $sessionId->toString(),
                'triggered_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            ];

            $state->setIsLocked(true)
                ->setCurrentArtifacts($currentArtifacts)
                ->setPendingTasks([])
            ;
        }

        if ($goal) {
            $goal->setCurrentStatus($rollbackSucceeded ? 'ROLLED_BACK' : 'ROLLBACK_FAILED');
        }

        $this->entityManager->flush();
        $this->clearCacheItem($sessionId);

        $this->writeToShadowLog(
            sagaEvent: $rollbackSucceeded ? SagaLogEventLabels::FAILED : SagaLogEventLabels::ERROR,
            transition: ($rollbackSucceeded ? 'ROLLED_BACK' : 'ROLLBACK_FAILED') . "::{$sessionId}",
            message: $reason . ' :: ' . json_encode($rollbackResults)
        );
    }

    /**
     * @param CompensationJournalEntry[] $journalEntries
     * @return array{executed: array<int, array<string, mixed>>, failed: array<int, array<string, mixed>>}
     */
    private function executeCompensatingActions(array $journalEntries): array
    {
        if ($journalEntries === []) {
            return ['executed' => [], 'failed' => []];
        }

        $clientsByTool = [];
        $connectedClients = [];
        $results = ['executed' => [], 'failed' => []];

        try {
            foreach ($journalEntries as $entry) {
                $toolName = $entry->getCompensatorTool();

                if (!isset($clientsByTool[$toolName])) {
                    $client = $this->findClientForTool($toolName);

                    if (!$client) {
                        $this->markCompensatingActionStatus(
                            $entry->getId(),
                            'ROLLBACK_FAILED',
                            "No MCP client supports compensator tool '{$toolName}'."
                        );

                        $results['failed'][] = [
                            'entry_id' => $entry->getId(),
                            'tool' => $toolName,
                            'reason' => "No MCP client supports compensator tool '{$toolName}'.",
                        ];
                        continue;
                    }

                    $client->connect();
                    $clientsByTool[$toolName] = $client;
                    $connectedClients[spl_object_hash($client)] = $client;
                }

                $client = $clientsByTool[$toolName];

                try {
                    $response = $client->callTool($toolName, $entry->getCompensatorPayload());
                    $toolResult = $response['result']['content'][0]['text'] ?? null;
                    $decodedResult = is_string($toolResult) ? json_decode($toolResult, true) : null;

                    if (isset($response['error'])) {
                        $failureReason = $response['error']['message'] ?? 'Unknown MCP compensation error';
                        $this->markCompensatingActionStatus($entry->getId(), 'ROLLBACK_FAILED', $failureReason);
                        $results['failed'][] = [
                            'entry_id' => $entry->getId(),
                            'tool' => $toolName,
                            'reason' => $failureReason,
                        ];
                        continue;
                    }

                    if (is_array($decodedResult) && isset($decodedResult['status']) && in_array(strtoupper((string) $decodedResult['status']), ['FAILED', 'ERROR'], true)) {
                        $failureReason = (string) ($decodedResult['error'] ?? 'Compensator returned a failed domain status.');
                        $this->markCompensatingActionStatus($entry->getId(), 'ROLLBACK_FAILED', $failureReason);
                        $results['failed'][] = [
                            'entry_id' => $entry->getId(),
                            'tool' => $toolName,
                            'reason' => $failureReason,
                            'payload' => $decodedResult,
                        ];
                        continue;
                    }

                    $this->markCompensatingActionStatus($entry->getId(), 'COMPENSATED');
                    $results['executed'][] = [
                        'entry_id' => $entry->getId(),
                        'tool' => $toolName,
                        'payload' => $decodedResult ?? $response,
                    ];
                } catch (\Throwable $e) {
                    $this->markCompensatingActionStatus($entry->getId(), 'ROLLBACK_FAILED', $e->getMessage());
                    $results['failed'][] = [
                        'entry_id' => $entry->getId(),
                        'tool' => $toolName,
                        'reason' => $e->getMessage(),
                    ];
                }
            }
        } finally {
            foreach ($connectedClients as $client) {
                $client->disconnect();
            }
        }

        return $results;
    }

    private function findClientForTool(string $toolName): ?ClientInterface
    {
        foreach ($this->mcpClientRegistry->getClients() as $client) {
            if ($client->supportsTool($toolName)) {
                return $client;
            }
        }

        foreach ($this->mcpClientRegistry->getClients() as $client) {
            $client->connect();

            try {
                if ($client->supportsTool($toolName)) {
                    return $client;
                }
            } finally {
                $client->disconnect();
            }
        }

        return null;
    }

    public function validateToolCall(string $toolName, array $payload, ValidationInterface $validation): bool
    {
        $validationContext = $payload['__validation_context'] ?? [];
        unset($payload['__validation_context']);

        $this->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::MCP_EXECUTION,
            toolCallJson: [
                'payload' => $payload,
            ],
            transition: "MCP_CLIENT_POLICY_VALIDATION::{$toolName}",
            message: 'MCP Client Policy validation started.'
        );

        foreach ($validation->getSyntaxRules() as $rule) {
            if ($rule->getToolName() === $toolName) {
                $value = $payload[$rule->getArgumentName()] ?? null;

                if (!$rule->isSatisfiedBy($value)) {
                    $this->writeToShadowLog(
                        sagaEvent: SagaLogEventLabels::MCP_EXECUTION_ERROR,
                        toolCallJson: [
                            'payload' => $payload,
                            'rule' => $rule->getArgumentName(),
                            'value' => $value,
                        ],
                        transition: "MCP_CLIENT_POLICY_BLOCK_SYNTAX::{$toolName}",
                        message: 'MCP Client Policy Block validation policy blocked the tool call.'
                    );
                    return false;
                }
            }
        }

        foreach ($validation->getSemanticRules() as $rule) {
            if ($rule->getToolName() === $toolName) {
                $value = $payload[$rule->getArgumentName()] ?? null;

                if (!$rule->isSatisfiedBy($value)) {
                    $this->writeToShadowLog(
                        sagaEvent: SagaLogEventLabels::MCP_EXECUTION_ERROR,
                        toolCallJson: [
                            'payload' => $payload,
                            'rule' => $rule->getArgumentName(),
                            'value' => $value,
                        ],
                        transition: "MCP_CLIENT_POLICY_BLOCK_SEMANTIC::{$toolName}",
                        message: 'MCP Client Policy Block validation policy blocked the tool call.'
                    );
                    return false;
                }
            }
        }

        if (is_array($validationContext) && isset($validationContext['session_id']) && is_string($validationContext['session_id'])) {
            $runtimeContext = $this->runtimeContextStore->get($validationContext['session_id']);

            if (is_array($runtimeContext)) {
                $runtimeValidation = $this->runtimeValidationPolicyEvaluator->evaluate($toolName, $payload, $runtimeContext);

                if (!$runtimeValidation['allowed']) {
                    $this->writeToShadowLog(
                        sagaEvent: SagaLogEventLabels::MCP_EXECUTION_ERROR,
                        toolCallJson: [
                            'task_id' => $validationContext['task_id'] ?? null,
                            'session_id' => $validationContext['session_id'],
                            'matched_rule' => $runtimeValidation['matched_rule'],
                        ],
                        transition: "RUNTIME_POLICY_BLOCK::{$toolName}",
                        message: (string) ($runtimeValidation['reason'] ?? 'Runtime validation policy blocked the tool call.')
                    );

                    return false;
                }

                $this->writeToShadowLog(
                    sagaEvent: SagaLogEventLabels::MCP_EXECUTION,
                    toolCallJson: [
                        'task_id' => $validationContext['task_id'] ?? null,
                        'session_id' => $validationContext['session_id'],
                        'matched_rule' => $runtimeValidation['matched_rule'],
                    ],
                    transition: "RUNTIME_POLICY_ALLOW::{$toolName}",
                    message: 'Runtime validation policy accepted the tool call.'
                );

                $updatedRuntimeContext = $this->markRuntimePolicyStateTransition($toolName, $payload, $runtimeContext);
                if ($updatedRuntimeContext !== $runtimeContext) {
                    $this->runtimeContextStore->persist($validationContext['session_id'], $updatedRuntimeContext);
                }
            }
        }

        $this->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::MCP_EXECUTION,
            transition: "VALIDATE::{$toolName}"
        );

        return true;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $runtimeContext
     * @return array<string, mixed>
     */
    private function markRuntimePolicyStateTransition(string $toolName, array $payload, array $runtimeContext): array
    {
        if (!isset($runtimeContext['policy_state']) || !is_array($runtimeContext['policy_state'])) {
            $runtimeContext['policy_state'] = [];
        }

        switch ($toolName) {
            case 'requestApproval':
                $runtimeContext['policy_state']['approval_requested'] = true;
                $runtimeContext['policy_state']['approval_request_type'] = (string) ($payload['requestType'] ?? '');
                $runtimeContext['policy_state']['approval_summary'] = (string) ($payload['summary'] ?? '');
                $runtimeContext['policy_state']['approval_timestamp'] = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
                break;

            case 'createInvoice':
                $runtimeContext['policy_state']['invoice_create_attempted'] = true;
                $runtimeContext['policy_state']['invoice_txn_id'] = (string) ($payload['txn_id'] ?? '');
                $runtimeContext['policy_state']['invoice_timestamp'] = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
                break;

            case 'sendEmail':
                $runtimeContext['policy_state']['last_email_recipient'] = (string) ($payload['to'] ?? '');
                $runtimeContext['policy_state']['email_dispatch_count'] = (int) ($runtimeContext['policy_state']['email_dispatch_count'] ?? 0) + 1;
                break;
        }

        return $runtimeContext;
    }
}
