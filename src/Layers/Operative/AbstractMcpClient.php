<?php declare(strict_types=1);

namespace App\Layers\Operative;

use App\Attribute\McpClient;
use App\Exceptions\CriticalException;
use App\Exceptions\HaltException;
use App\Interfaces\ClientInterface;
use App\Interfaces\ProcessRunnerInterface;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Layers\Operative\Event\McpResponseEvent;
use App\Layers\Saga\SagaLogEventLabels;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Starts a thread for the client to act asynchronously
 */
abstract class AbstractMcpClient implements ClientInterface
{
    private $process;
    private $pipes;
    private int $messageId = 1;

    private string $outBuffer = '';
    private string $errBuffer = '';

    private array $discoveredTools = [];
    private array $validationContext = [];

    public function __construct(
        private readonly SagaExecutionCoordinatorInterface $sec,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly ProcessRunnerInterface $processRunner,
        private readonly KernelInterface $kernel
    ) {}

    public function connect(): void
    {
        $command = McpClient::serverCommand($this);
        $projectDir = $this->kernel->getProjectDir();
        $this->processRunner->start($command, $projectDir);

        $initialize = [
            'protocolVersion' => McpClient::protocolVersion($this),
            'capabilities'    => new \stdClass(),
            'clientInfo'      => [
                'name' => McpClient::name($this),
                'version' => McpClient::version($this),
            ]
        ];

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::MCP_EXECUTION,
            transition: 'MCP Client Handshake',
            message: "Initializing MCP Client: {$initialize['clientInfo']['name']} v{$initialize['clientInfo']['version']}"
        );

        // 1. Send Initialize Request
        $this->sendToServer('initialize', $initialize);
        $this->readNextMessage();

        // 2. Send Initialized Notification (Must NOT have an ID)
        $this->sendToServer('notifications/initialized', [], true);

        // 3. Request Available Tools
        $this->sendToServer('tools/list', []);
        $toolsResponse = $this->readNextMessage();

        // 4. Cache the discovered tools!
        if (isset($toolsResponse['result']['tools'])) {
            foreach ($toolsResponse['result']['tools'] as $tool) {
                $this->discoveredTools[$tool['name']] = $tool;
            }
        }

        $shortName = $this->getMcpClientName();

        $this->sec->registerClient($shortName, $this->discoveredTools);

        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::MCP_EXECUTION,
            toolCallJson: $this->discoveredTools,
            transition: "[MCP Client] {$shortName} discovered " . count($this->discoveredTools) . " tools."
        );
    }

    public function getMcpClientName(): string
    {
        return (new \ReflectionClass($this))->getShortName();
    }

    public function setValidationContext(array $context): void
    {
        $this->validationContext = $context;
    }

    public function clearValidationContext(): void
    {
        $this->validationContext = [];
    }

    /**
     * Synchronous loop used ONLY during the connection handshake to block until a message arrives.
     */
    private function readNextMessage(int $timeoutSeconds = 1): array
    {
        while (true) {
            if (!$this->processRunner->isRunning()) {
                throw new CriticalException("MCP Client Thread", "MCP Process died unexpectedly during handshake. STDERR: " . $this->errBuffer);
            }

            $output = $this->processRunner->read($timeoutSeconds);

            if (!empty($output['stderr'])) {
                $this->errBuffer .= $output['stderr'];
                if (str_ends_with($output['stderr'], "\n")) {
                    $this->sec->writeToShadowLog(
                        sagaEvent: SagaLogEventLabels::MCP_EXECUTION_ERROR,
                        message: "MCP Server Error: " . trim($this->errBuffer)
                    );
                    $this->errBuffer = '';
                }
            }

            if (!empty($output['stdout'])) {
                $this->outBuffer .= $output['stdout'];
                if (str_ends_with($output['stdout'], "\n")) {
                    $fullMessage = trim($this->outBuffer);
                    $this->outBuffer = '';

                    if (!empty($fullMessage)) {
                        $decoded = json_decode($fullMessage, true);
                        if (is_array($decoded) && isset($decoded['jsonrpc'])) {
                            return $decoded;
                        }
                    }
                }
            }
        }
    }

    public function getDiscoveredSchemas(): array
    {
        return $this->discoveredTools;
    }

    public function supportsTool(string $toolName): bool
    {
        return array_key_exists($toolName, $this->discoveredTools);
    }

    public function dispatchToolCall(string $toolName, array $arguments): void
    {
        $validationPayload = $arguments;
        if ($this->validationContext !== []) {
            $validationPayload['__validation_context'] = $this->validationContext;
        }

        $isValid = $this->sec->validateToolCall($toolName, $validationPayload, $this->getValidationRules());

        if (!$isValid) {
            throw new HaltException(
                "MCP Client " . $this->getMcpClientName(),
                "SAGA HALT: Validation failed for tool '{$toolName}'."
            );
        }

        $this->sendToServer('tools/call', [
            'name' => $toolName,
            'arguments' => empty($arguments) ? new \stdClass() : $arguments
        ]);
    }

    public function callTool(string $toolName, array $arguments): array
    {
        $this->dispatchToolCall($toolName, $arguments);

        return $this->readNextMessage(timeoutSeconds: 5);
    }

    public function waitForResponse(): array
    {
        if (!$this->processRunner->isRunning()) {
            throw new CriticalException("MCP Client Thread", "Process not running.");
        }

        $eventsFired = [];
        $output = $this->processRunner->read(0);

        if (!empty($output['stderr'])) {
            $this->errBuffer .= $output['stderr'];
            if (str_ends_with($output['stderr'], "\n")) {
                $fullError = trim($this->errBuffer);
                $this->errBuffer = '';

                if (!empty($fullError)) {
                    $event = new McpResponseEvent([$fullError]);
                    $this->dispatcher->dispatch($event, McpResponseEvent::NAME);
                    $eventsFired[] = 'error';
                }
            }
        }

        if (!empty($output['stdout'])) {
            $this->outBuffer .= $output['stdout'];
            if (str_ends_with($output['stdout'], "\n")) {
                $fullMessage = trim($this->outBuffer);
                $this->outBuffer = '';

                if (!empty($fullMessage)) {
                    $decoded = json_decode($fullMessage, true);
                    if (is_array($decoded) && isset($decoded['jsonrpc'])) {
                        $event = new McpResponseEvent($decoded);
                        $this->dispatcher->dispatch($event, McpResponseEvent::NAME);
                        $eventsFired[] = 'response';
                    }
                }
            }
        }

        return $eventsFired;
    }

    private function sendToServer(string $method, array $params, bool $isNotification = false): void
    {
        $payload = [
            'jsonrpc' => '2.0',
            'method'  => $method,
            'params'  => empty($params) ? new \stdClass() : $params
        ];

        if (!$isNotification) {
            $payload['id'] = $this->messageId++;
        }

        $json = json_encode($payload) . "\n";

        $this->processRunner->write($json);
    }

    public function disconnect(): void
    {
        $this->clearValidationContext();
        $this->processRunner->stop();
    }

    abstract public function getValidationRules(): ValidationInterface;
}
