<?php declare(strict_types=1);

namespace App\Layers\Executive;

use App\Exceptions\CriticalException;
use App\Interfaces\RuntimeContextStoreInterface;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Layers\Agentic\A2aMessageBusRouter;
use App\Layers\Agentic\Registry\A2aCuratedRegistry;
use App\Layers\Executive\Event\TaskCompletedEvent;
use App\Layers\Saga\SagaLogEventLabels;
use App\Service\LlmRuntimeConfig;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class SupervisorAgent
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly A2aMessageBusRouter $a2aMessageBusRouter,
        private readonly A2aCuratedRegistry $registry,
        private readonly SagaExecutionCoordinatorInterface $sec,
        private readonly LlmRuntimeConfig $llmRuntimeConfig,
        private readonly RuntimeContextStoreInterface $runtimeContextStore,
    )
    {}

    public function orchestrate (string $objective, array $runtimeContext = []): string|Uuid
    {
        $planId = Uuid::v4();

        $this->sec->startSession(
            sessionId: $planId,
            description:  $objective,
            initiator: "HUMAN"
        );

        if ($runtimeContext !== []) {
            $runtimeContext['session_id'] = $planId->toString();
            $runtimeContext['objective'] = $objective;
            $this->runtimeContextStore->persist($planId, $runtimeContext);

            $this->sec->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::STATE_UPDATE,
                transition: "RUNTIME_CONTEXT::{$planId}",
                message: json_encode([
                    'workflow' => $runtimeContext['workflow'] ?? null,
                    'has_validation_policy' => isset($runtimeContext['validation_policy']),
                    'rollback_enabled' => $runtimeContext['rollback']['enabled'] ?? null,
                ], JSON_THROW_ON_ERROR)
            );
        }

        // A2A Work Agents
        $availablePersonas = $this->registry->getAvailablePersonas();

        $planDAG = new CreatePlanTool('createPlan', $availablePersonas);

        $tools = [
            $planDAG->getDefinition()
        ];

        $agentDescriptions = [];
        foreach ($this->registry->getAllCards() as $persona => $card) {
            $skills = join("; ", array_map(fn($skill) => $skill->description, $card->skills));
            $agentDescriptions[] = "- **{$persona}**: {$skills}.";
        }
        $agentPromptList = implode("\n", $agentDescriptions);

        $systemPrompt = <<<PROMPT
You are the Executive Supervisor of the MASDR3A architecture.
Break the user's objective into a structured plan using the `createPlan` tool.
Identify which steps can happen in parallel (no dependencies) and which must happen sequentially.
When file paths are provided, ALWAYS pass them to the appropriate persona.

CRITICAL INSTRUCTION: You must ALWAYS use the `createPlan` tool to respond, even for simple mathematical or factual queries. You must delegate the work to the appropriate persona. Do NOT answer the user directly.

Available Personas:
{$agentPromptList}
PROMPT;

        $payload = [
            'model' => $this->llmRuntimeConfig->getSupervisorModel(),
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $objective]
            ],
            'tools' => $tools,
            'stream' => false
        ];
        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION,
            promptPayload: json_encode($payload),
            message: "[Supervisor Agent] Orchestrating: {$objective}"
        );

        try {
            $response = $this->httpClient->request('POST', $this->llmRuntimeConfig->getEndpoint(), [
                'json' => $payload
            ]);

            $message = $response->toArray()['message'];

            $this->sec->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION,
                promptPayload: json_encode($message),
                message: "[Supervisor Agent] LLM Plan Response: {$objective}"
            );

            if (!empty($message['tool_calls'])) {
                $arguments = $message['tool_calls'][0]['function']['arguments'];
                if (is_string($arguments)) $arguments = json_decode($arguments, true);

                $planState = ['plan_id' => $planId, 'tasks' => []];

                $pendingTasks = [];

                $this->sec->writeToShadowLog(
                    sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION,
                    promptPayload: json_encode($arguments),
                    message: "[Supervisor Agent] CreatePlan with arguments: " . json_encode($arguments)
                );

                foreach ($arguments['tasks'] as $task) {
                    $task_ = new Task(
                        step_id: $task['step_id'],
                        persona: $task['persona'],
                        goal: $task['goal'],
                        depends_on: $task['depends_on'] ?? [],
                        status: TaskStatus::PENDING,
                    );

                    $planState['tasks'][$task_->step_id] = $task_;

                    $pendingTasks[] = $task_->header();
                }

                $this->sec->updateGlobalState(
                    sessionId: $planId,
                    pendingTasks: $pendingTasks,
                    executedTasks: [],
                    artifacts: []
                );


                $item = $this->sec->getCache($planId);
                $this->sec->setCacheItem($item, $planState);

                $this->sec->writeToShadowLog(
                    sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION,
                    promptPayload: json_encode($arguments['tasks']),
                    message: "[Supervisor Agent] Plan created: [{$planId}] with " . count($arguments['tasks']) . " steps."
                );

                foreach ($planState['tasks'] as $key => $task) {
                    $this->sec->writeToShadowLog(
                        sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION,
                        promptPayload: json_encode($task),
                        message: "[Supervisor Agent] Task ({$key}): [{$task->step_id}] -> {$task->persona} -> {$task->goal}"
                    );
                }

                $this->advancePlan($planId);
                return $planId;
            }
        } catch (\Throwable $e) {
            if ($e instanceof CriticalException) {
                $this->sec->catchError($e);
                throw $e;
            }

            $exception = new CriticalException(
                '[Supervisor Agent]',
                "Failed to orchestrate objective $objective: " . $e->getMessage()
            );
            $this->sec->catchError($exception);
            throw $exception;
        }

        return 'failed';
    }

    #[AsEventListener(event: TaskCompletedEvent::class)]
    public function onTaskCompleted(TaskCompletedEvent $event): void
    {
        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::WORKER_AGENT_EXECUTION_RESULT,
            transition: "[Supervisor Agent]",
            message: "[Supervisor Agent] Received Task Completed Event: {$event->taskId} -> {$event->status} -> {$event->artifact}"
        );

        $parts = explode('::', $event->taskId);
        if (count($parts) !== 2) return;

        [$planId, $stepId] = $parts;

        $sessionId = Uuid::fromString($planId);

        if ($this->sec->isSessionLocked($sessionId)) {
            $this->sec->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION_RESULT,
                transition: "[Supervisor Agent]",
                message: "[Supervisor Agent] Ignoring task completion for locked plan {$planId}."
            );
            return;
        }

        $item = $this->sec->getCache($planId);
        if (!$this->sec->getCacheIsHit($item)) return;

        $planState = $item->get();

        if (!isset($planState['tasks'][$stepId])) return;

        $taskStatus = TaskStatus::tryFrom($event->status) ?? TaskStatus::SUCCESS;
        $artifact = $event->artifact;



        $planState['tasks'][$stepId]->status = $taskStatus;
        $planState['tasks'][$stepId]->artifact = $artifact;

        $this->sec->setCacheItem($item, $planState);

        $this->sec->updateGlobalState(
            sessionId: $sessionId,
            pendingTasks: [],
            executedTasks: [$planState['tasks'][$stepId]->header()],
            artifacts: [$planState['tasks'][$stepId]->artifact]
        );

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION_RESULT,
            transition: "[Supervisor Agent]",
            message: "[Supervisor Agent] Task {$stepId} completed. Plan: {$planId}."
        );

        if ($planState['tasks'][$stepId]->status === TaskStatus::FAILED) {
            $this->sec->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION_RESULT,
                transition: "[Supervisor Agent]",
                message: "[Supervisor Agent] Task {$stepId} failed. Triggering compensating transaction for plan {$planId}."
            );

            $this->sec->triggerCompensatingTransaction(
                reason: "Downstream task failure at step {$stepId}: {$event->artifact}",
                sessionId: $sessionId
            );

            return;
        }

        $this->advancePlan($planId);
    }

    private function advancePlan(string|Uuid $planId): void
    {
        $sessionId = $planId instanceof Uuid ? $planId : Uuid::fromString((string) $planId);

        if ($this->sec->isSessionLocked($sessionId)) {
            $this->sec->clearCacheItem($sessionId);
            $this->sec->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION_RESULT,
                transition: "[Supervisor Agent]",
                message: "[Supervisor Agent] Plan {$sessionId} is locked. Skipping advance."
            );
            return;
        }

        $item = $this->sec->getCache($planId);

        if (!$this->sec->getCacheIsHit($item)) {
            $this->sec->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION_RESULT,
                transition: "[Supervisor Agent]",
                message: "[Supervisor Agent] No cache mirror found for plan {$sessionId}. Using persisted state only."
            );
            return;
        }

        $planState = $this->sec->getCacheItem($item);
        $isPlanComplete = true;

        foreach ($planState['tasks'] as $stepId => &$task) {
            if (
                $task->status !== TaskStatus::COMPLETED &&
                $task->status !== TaskStatus::FAILED &&
                $task->status !== TaskStatus::SUCCESS
            ) {
                $isPlanComplete = false;
            }

            if ($task->status === TaskStatus::PENDING) {
                $canStart = true;
                $compiledContext = [];

                foreach ($task->depends_on as $depStepId) {
                    $depTask = $planState['tasks'][$depStepId] ?? null;

                    if (!$depTask || $depTask->status !== TaskStatus::SUCCESS) {
                        $canStart = false;
                        break;
                    }

                    $compiledContext["Output from {$depStepId}"] = $depTask->artifact;
                }

                if ($canStart) {
                    $task->status = TaskStatus::RUNNING;
                    $taskId = "{$planId}::{$stepId}";

                    $this->dispatchToBus($task->persona, $taskId, $task->goal, $compiledContext);
                }
            }

            $this->sec->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION,
                transition: "[Worker Agent]",
                message: "[Supervisor Agent] Checking task status: {$stepId} -> {$task->status->value}"
            );
        }

        $this->sec->setCacheItem($item, $planState);

        if ($isPlanComplete) {
            $this->sec->completeSession($sessionId);
            $this->sec->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION_RESULT,
                message: "[Supervisor Agent] Plan {$planId} is complete"
            );
        }
    }

    public function resumePlan(string|Uuid $planId): void
    {
        $this->advancePlan($planId);
    }

    private function dispatchToBus(string $persona, string $taskId, string $goal, array $context): void
    {
        $card = $this->registry->getCardForPersona($persona);

        if (is_null($card)) {
            throw new CriticalException("[Supervisor Agent] ", "No card found for persona: {$persona}. Available cards: " . join(", ", $this->registry->getAvailablePersonas()) . "");
        }

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION,
            transition: "[Worker Agent]",
            message: "[Supervisor Agent] Dispatching task to Agent Bus: {$persona} -> {$taskId}"
        );

        $this->a2aMessageBusRouter->dispatchTask(
            persona: $persona,
            taskId: $taskId,
            goal: $goal,
            context: $context
        );

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION,
            transition: "[Worker Agent]",
            message: "[Supervisor Agent] A2A message bus accepted task dispatch: {$taskId}"
        );
    }
}
