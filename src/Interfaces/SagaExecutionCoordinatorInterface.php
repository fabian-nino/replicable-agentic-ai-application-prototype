<?php declare(strict_types=1);

namespace App\Interfaces;

use App\Layers\Saga\SagaLogEventLabels;
use Symfony\Component\Uid\Uuid;

interface SagaExecutionCoordinatorInterface
{
    public function startSession(Uuid $sessionId, string $description, string $initiator = "HUMAN"): void;
    public function completeSession(Uuid $sessionId): void;
    public function updateGlobalState(Uuid $sessionId, array $pendingTasks, array $executedTasks, array $artifacts): void;
    public function lockSession (Uuid $sessionId): void;

    public function getCache(string $sessionId);
    public function getCacheIsHit(&$item);
    public function getCacheItem(&$item);
    public function setCacheItem(&$item, &$value);
    public function clearCacheItem(string|Uuid $sessionId): void;
    public function isSessionLocked(Uuid $sessionId): bool;

    public function registerAgentCard(string $identity, string $endpoint, array $skills, ?string $template = null): void;

    public function registerClient(string $clientId, array $tools): void;

    public function catchError(Masdr3aErrorInterface $e): void;
    public function writeToShadowLog(SagaLogEventLabels $sagaEvent, string $promptPayload = "", array $toolCallJson = [], ?string $ragContext = null, string $transition = "", string $message = ""): void;
    public function recordCompensatingAction(
        Uuid $sessionId,
        string $stepId,
        string $targetSystem,
        string $actionType,
        string $compensatorTool,
        array $compensatorPayload,
        array $metadata = []
    ): void;
    public function getPendingCompensatingActions(Uuid $sessionId): array;
    public function markCompensatingActionStatus(int $entryId, string $status, ?string $failureReason = null): void;
    public function triggerCompensatingTransaction(string $reason, ?Uuid $sessionId = null): void;

    public function validateToolCall(string $toolName, array $payload, ValidationInterface $validation): bool;
}
