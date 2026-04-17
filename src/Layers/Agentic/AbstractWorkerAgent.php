<?php declare(strict_types=1);

namespace App\Layers\Agentic;

use App\Attribute\WorkerAgent;
use App\Exceptions\CriticalException;
use App\Exceptions\HaltException;
use App\Exceptions\RetryException;
use App\Interfaces\A2aAgentInterface;
use App\Interfaces\ClientInterface;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCard;
use App\Layers\Agentic\Event\WorkerAgentErrorEvent;
use App\Layers\Operative\Event\McpResponseEvent;
use App\Layers\Saga\SagaLogEventLabels;
use App\Registry\McpClientRegistry;
use App\Service\LlmRuntimeConfig;
use Exception;
use ReflectionClass;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Base class for all Worker Agents.
 * It implements the Worker Agent functionality
 */
abstract class AbstractWorkerAgent implements A2aAgentInterface
{
    private bool $isFinished = false;
    private string $finalArtifact = '';
    private ?string $currentTaskId = null;
    private ?string $currentSessionId = null;
    private ?string $pendingToolName = null;
    private array $pendingToolArguments = [];
    /** @var array<int, array{name: string, arguments: array<string, mixed>, raw: array<string, mixed>}> */
    private array $queuedToolCalls = [];

    // Full LLM Chat Context
    private array $history = [];

    /** @var ClientInterface[] */
    private array $mcpClients;

    public function __construct(
        private readonly HttpClientInterface               $httpClient,
        private readonly EventDispatcherInterface          $dispatcher,
        private readonly McpClientRegistry                 $mcpClientRegistry,
        private readonly SagaExecutionCoordinatorInterface $sec,
        private readonly LlmRuntimeConfig                  $llmRuntimeConfig,
    )
    {
        // Instruction from the specific worker agent
        $instruction = WorkerAgent::instruction($this);

        $instruction .=
            " CRITICAL INSTRUCTION: You must execute your actions by triggering the provided tools using the official tool_call format. " .
            "Do NOT simply write out a JSON block or write code in your text response. You MUST use the actual tool_call API. " .
            "You are running in an autonomous background queue. NEVER ask the user for missing information. Make reasonable assumptions for missing fields (like writing a sensible subject line). " .
            "If you need to send an email, use the tool. Only provide conversational text when you have fully completed the objective.";

        $this->history[] = [
            'role' => 'system',
            'content' => $instruction,
        ];

        $this->mcpClients = $this->mcpClientRegistry->getClients();
    }

    /**
     * Name of the Worker Agent acting on a task.
     */
    public function getAgentName(): string
    {
        $reflection = new ReflectionClass($this);
        return $reflection->getShortName();
    }

    /**
     * Method that returns the A2A Agent card that's passed onto the supervisor Agent.
     */
    abstract public function getAgentCard(): A2aAgentCard;

    /**
     * @param array<string, mixed> $context
     * @return string[]|null
     */
    protected function allowedToolNames(string $goal, array $context): ?array
    {
        return null;
    }

    protected function processTask(string $taskId, string $goal, array $context): void
    {
        $this->currentTaskId = $taskId;
        $this->currentSessionId = $this->extractSessionId($taskId);

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::STARTED,
            transition: "[Worker Agent]: " . $this->getAgentName(),
            message: "[Worker Agent] Task $taskId to be processed by: {$this->getAgentName()}"
        );

        try {
            $artifact = $this->instruct($goal, $context);
            $this->fireWebhook($taskId, 'SUCCESS', $artifact);
        } catch (\Throwable $e) {
            $haltException = new HaltException(
                "[Worker Agent] " . $this->getAgentName(),
                $e->getMessage()
            );
            $this->dispatcher->dispatch(new WorkerAgentErrorEvent($haltException));
            $this->fireWebhook($taskId, 'FAILED', $e->getMessage());
        } finally {
            $this->currentTaskId = null;
            $this->currentSessionId = null;
            $this->pendingToolName = null;
            $this->pendingToolArguments = [];
            $this->queuedToolCalls = [];
        }
    }

    private function fireWebhook(string $taskId, string $status, string $artifact): void
    {
        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::WORKER_AGENT_EXECUTION_RESULT,
            transition: "[Orchestator]",
            message: "[Worker Agent] Task $taskId completed with status: $status. Updating Orchestrator via webhook." .
            " Artifact: $artifact"
        );

        $webhookUrl = 'http://127.0.0.1:8000/api/webhook/a2a-completion';

        try {
            $response = $this->httpClient->request('POST', $webhookUrl, [
                'timeout' => 300,
                'json' => [
                    'taskId' => $taskId,
                    'status' => $status,
                    'finalArtifact' => $artifact
                ],
                'verify_peer' => false,
                'verify_host' => false,
            ]);

            $code = $response->getStatusCode();

            $this->sec->writeToShadowLog(
                sagaEvent: SagaLogEventLabels::WORKER_AGENT_EXECUTION_RESULT,
                transition: "[Worker agent] Webhook acknowledged with status: $code]",
            );
        } catch (Exception|TransportExceptionInterface $e) {
            $this->sec->catchError(new CriticalException("[Worker Agent] " . $this->getAgentName(), "Failed to reach Orchestrator: " . $e->getMessage()));
        }
    }

    public function instruct(string $goal, array $context = []): string
    {
        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::WORKER_AGENT_EXECUTION,
            message: "[Worker Agent] New Task Received: $goal"
        );

        $prompt = $goal;
        if (!empty($context)) {
            $prompt .= "\n\nCONTEXT FROM PREVIOUS STEPS:\n" . json_encode($context);
        }

        $this->history[] = ['role' => 'user', 'content' => $prompt];
        $this->isFinished = false;
        $this->finalArtifact = '';

        // Start Operating layer listener
        $this->dispatcher->addListener(McpResponseEvent::NAME, [$this, 'onToolResponse']);

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::WORKER_AGENT_EXECUTION,
            message: "[Worker Agent] Booting MCP Clients..."
        );

        foreach ($this->mcpClients as $client) {
            $client->setValidationContext([
                'task_id' => $this->currentTaskId,
                'session_id' => $this->currentSessionId,
                'worker_agent' => $this->getAgentName(),
            ]);
            $client->connect();
        }

        try {
            $this->think();

            while (!$this->isFinished) {
                foreach ($this->mcpClients as $client) {
                    $client->waitForResponse();
                }
                usleep(50000);
            }

            return $this->finalArtifact;

        } finally {
            $this->dispatcher->removeListener(McpResponseEvent::NAME, [$this, 'onToolResponse']);
            foreach ($this->mcpClients as $client) {
                $client->disconnect();
            }
        }
    }

    private function think(): void
    {
        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::WORKER_AGENT_EXECUTION,
            toolCallJson: ["mcpClientsCount" => count($this->mcpClients)],
            transition: "[Worker Agent]: Thinking..." . $this->getAgentName()
        );


        $allowedToolNames = $this->allowedToolNames(
            (string) ($this->history[array_key_last($this->history)]['content'] ?? ''),
            []
        );

        $tools = [];
        foreach ($this->mcpClients as $client) {
            foreach ($client->getDiscoveredSchemas() as $schema) {
                $toolName = (string) ($schema['name'] ?? '');
                if ($allowedToolNames !== null && !in_array($toolName, $allowedToolNames, true)) {
                    continue;
                }

                $tools[] = [
                    'type' => 'function',
                    'function' => [
                        'name' => $toolName,
                        'description' => $schema['description'] ?? '',
                        'parameters' => $schema['inputSchema'] ?? ['type' => 'object', 'properties' => []]
                    ]
                ];
            }
        }

        $tools = array_unique($tools, SORT_REGULAR);
        $tools = array_values($tools);

        $workerLLMPayload = [
            'model' => $this->llmRuntimeConfig->getWorkerModel(),
            'messages' => $this->history,
            'tools' => $tools,
            'stream' => false
        ];

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::WORKER_AGENT_EXECUTION,
            promptPayload: json_encode($this->history),
            transition: "[Worker Agent]: " . $this->getAgentName(),
            message: "[Worker Agent] Sending prompt..." . json_encode($workerLLMPayload)
        );

        try {
            $response = $this->httpClient->request('POST', $this->llmRuntimeConfig->getEndpoint(), [
                'timeout' => 300,
                'json' => $workerLLMPayload
            ]);

            if ($response->getStatusCode() !== 200) {
                $errorMessage = $response->getContent(false);
                $errorMessage .= json_encode($workerLLMPayload);
                throw new CriticalException("[Worker Agent] " . $this->getAgentName(), "Failed to reach Model: " . $errorMessage);
            }

            $llmDecision = $response->toArray();
            $message = $llmDecision['message'];

        } catch (\Throwable $e) {
            $errorMessage = json_encode($workerLLMPayload);
            $error = new CriticalException("[Worker Agent] " . $this->getAgentName(), "Failed to reach Model: " . $e->getMessage() . " " . $errorMessage);
            $this->sec->catchError($error);
            throw $error;
        }


        $this->history[] = $message;

        if (!empty($message['tool_calls'])) {
            $this->queuedToolCalls = [];

            foreach ($message['tool_calls'] as $toolCallEnvelope) {
                $toolCall = $toolCallEnvelope['function'] ?? null;
                if (!is_array($toolCall) || !isset($toolCall['name'])) {
                    continue;
                }

                $arguments = $toolCall['arguments'] ?? [];
                if (is_string($arguments)) {
                    $arguments = json_decode($arguments, true) ?? [];
                }

                if (!is_array($arguments)) {
                    $arguments = [];
                }

                $this->queuedToolCalls[] = [
                    'name' => (string) $toolCall['name'],
                    'arguments' => $arguments,
                    'raw' => $toolCall,
                ];
            }

            if ($this->queuedToolCalls !== []) {
                $this->dispatchNextQueuedToolCall();
                return;
            }

            return;
        }

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::WORKER_AGENT_EXECUTION_RESULT,
            message: "[Worker Agent] Final Response Received: " . $message['content']
        );

        $this->finalArtifact = $message['content'];
        $this->isFinished = true;
    }

    public function onToolResponse(McpResponseEvent $event): void
    {
        $payload = $event->getPayload();

        if (isset($payload['error'])) {
            $errorMessage = $payload['error']['message'] ?? 'Unknown tool error';

            $this->sec->catchError(new WorkerAgentErrorEvent(new RetryException(
                "[Worker Agent] " . $this->getAgentName(),
                $errorMessage
            )));

            $this->sec->writeToShadowLog(sagaEvent: SagaLogEventLabels::ERROR, message:"[Worker Agent] Tool returned an ERROR: {$errorMessage}");

            throw new HaltException(
                "[Worker Agent] " . $this->getAgentName(),
                "The tool execution failed with error: {$errorMessage}"
            );
        }

        if (!isset($payload['result']['content'])) return;

        $this->sec->writeToShadowLog(message:"[Worker Agent] Received tool artifact from Operative layer.");

        $toolResultData = $payload['result']['content'][0]['text'] ?? '[]';
        $decodedToolResult = json_decode($toolResultData, true);

        if (is_array($decodedToolResult)) {
            $this->recordCompensationActionIfPresent($decodedToolResult);

            if ($this->isDomainFailurePayload($decodedToolResult)) {
                $failureMessage = $this->extractFailureMessage($decodedToolResult);

                $this->sec->catchError(new WorkerAgentErrorEvent(new HaltException(
                    "[Worker Agent] " . $this->getAgentName(),
                    $failureMessage
                )));

                $this->sec->writeToShadowLog(
                    sagaEvent: SagaLogEventLabels::ERROR,
                    message: "[Worker Agent] Domain tool failure detected: {$failureMessage}"
                );

                throw new HaltException(
                    "[Worker Agent] " . $this->getAgentName(),
                    $failureMessage
                );
            }
        }

        $this->history[] = [
            'role' => 'tool',
            'content' => $toolResultData
        ];

        $this->pendingToolName = null;
        $this->pendingToolArguments = [];

        if ($this->queuedToolCalls !== []) {
            $this->dispatchNextQueuedToolCall();
            return;
        }

        $this->think();
    }

    private function dispatchNextQueuedToolCall(): void
    {
        $nextToolCall = array_shift($this->queuedToolCalls);
        if ($nextToolCall === null) {
            return;
        }

        $toolName = $nextToolCall['name'];
        $arguments = $nextToolCall['arguments'];
        $toolCall = $nextToolCall['raw'];

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::WORKER_AGENT_EXECUTION,
            promptPayload: json_encode($this->history),
            toolCallJson: $toolCall,
            transition: "[Worker Agent]: " . $this->getAgentName() . " -> Executing Tool: {$toolName} with Args: " . json_encode($arguments)
        );

        $dispatched = false;
        foreach ($this->mcpClients as $client) {
            if ($client->supportsTool($toolName)) {
                $this->pendingToolName = $toolName;
                $this->pendingToolArguments = $arguments;
                $client->dispatchToolCall($toolName, $arguments);
                $dispatched = true;
                break;
            }
        }

        if ($dispatched) {
            return;
        }

        $this->queuedToolCalls = [];

        $error = new RetryException("[Worker Agent] " . $this->getAgentName(), "No connected MCP Client supports the tool '{$toolName}'.");

        $this->sec->catchError($error);

        $this->history[] = [
            'role' => 'tool',
            'content' => "Error: Tool '{$toolName}' is not available."
        ];
        $this->think();
    }

    private function isDomainFailurePayload(array $decodedToolResult): bool
    {
        $status = $decodedToolResult['status'] ?? null;

        if (is_string($status) && in_array(strtoupper($status), ['FAILED', 'ERROR'], true)) {
            return true;
        }

        return false;
    }

    private function extractFailureMessage(array $decodedToolResult): string
    {
        $toolName = $this->pendingToolName ?? 'unknown_tool';
        $error = $decodedToolResult['error'] ?? null;

        if (is_string($error) && $error !== '') {
            return "[{$toolName}] {$error}";
        }

        $status = $decodedToolResult['status'] ?? 'FAILED';

        return "[{$toolName}] Tool returned domain failure status: {$status}";
    }

    private function recordCompensationActionIfPresent(array $decodedToolResult): void
    {
        $compensationAction = $decodedToolResult['compensation_action'] ?? null;
        $status = $decodedToolResult['status'] ?? null;

        if (is_string($compensationAction)) {
            $decodedCompensationAction = json_decode($compensationAction, true);
            if (is_array($decodedCompensationAction)) {
                $compensationAction = $decodedCompensationAction;
            }
        }

        if (
            !is_array($compensationAction) ||
            !$this->currentTaskId ||
            (is_string($status) && in_array(strtoupper($status), ['FAILED', 'ERROR'], true))
        ) {
            return;
        }

        $parts = explode('::', $this->currentTaskId, 2);

        if (count($parts) !== 2) {
            return;
        }

        [$sessionId, $stepId] = $parts;

        if (
            !isset($compensationAction['target_system'], $compensationAction['action_type'], $compensationAction['compensator_tool']) ||
            !is_string($compensationAction['target_system']) ||
            !is_string($compensationAction['action_type']) ||
            !is_string($compensationAction['compensator_tool'])
        ) {
            return;
        }

        $payload = $compensationAction['compensator_payload'] ?? [];
        if (!is_array($payload)) {
            $payload = [];
        }

        $metadata = [
            'worker_agent' => $this->getAgentName(),
            'source_tool' => $this->pendingToolName,
            'source_arguments' => $this->pendingToolArguments,
            'result_identifiers' => array_intersect_key($decodedToolResult, array_flip(['TxnID', 'ListID', 'id', 'status'])),
        ];

        $this->sec->recordCompensatingAction(
            Uuid::fromString($sessionId),
            $stepId,
            $compensationAction['target_system'],
            $compensationAction['action_type'],
            $compensationAction['compensator_tool'],
            $payload,
            $metadata
        );
    }

    private function extractSessionId(string $taskId): ?string
    {
        $parts = explode('::', $taskId, 2);

        if (count($parts) !== 2 || trim($parts[0]) === '') {
            return null;
        }

        return $parts[0];
    }
}
