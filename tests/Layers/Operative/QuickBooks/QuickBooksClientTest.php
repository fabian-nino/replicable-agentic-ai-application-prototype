<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\QuickBooks;

use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\Event\McpResponseEvent;
use App\Layers\Operative\Process\ProcessRunner;
use App\Layers\Operative\QuickBooksMcpClient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-02')]
class QuickBooksClientTest extends TestCase
{
    private const SQLITE_DATABASE_URL = 'sqlite:///'.__DIR__.'/agentic_ai_prototype_2026-04-12.sqlite3';

    private QuickBooksMcpClient $client;
    private EventDispatcherInterface $dispatcher;

    protected function setUp(): void
    {
        putenv('APP_ENV=test');
        putenv('DATABASE_URL=' . self::SQLITE_DATABASE_URL);
        $_ENV['APP_ENV'] = 'test';
        $_ENV['DATABASE_URL'] = self::SQLITE_DATABASE_URL;
        $_SERVER['APP_ENV'] = 'test';
        $_SERVER['DATABASE_URL'] = self::SQLITE_DATABASE_URL;

        $secMock = $this->createStub(SagaExecutionCoordinatorInterface::class);
        $this->dispatcher = new EventDispatcher();
        $processRunner = new ProcessRunner();
        $kernel = new Kernel('test', true);

        $secMock->method('validateToolCall')->willReturnCallback([$this, 'validateToolCall']);

        $this->client = new QuickBooksMcpClient($secMock, $this->dispatcher, $processRunner, $kernel);
        $this->client->connect();
    }

    public function testGetInvoiceThroughRealProcess(): void
    {
        $tools = $this->client->getDiscoveredSchemas();
        $this->assertArrayHasKey('getInvoice', $tools, 'Failed to discover the getInvoice tool');

        $eventPayload = null;

        $this->dispatcher->addListener(McpResponseEvent::NAME, function (McpResponseEvent $event) use (&$eventPayload): void {
            $payload = $event->getPayload();

            if (isset($payload['result']) || isset($payload['error'])) {
                $eventPayload = $payload;
            }
        });

        $this->client->dispatchToolCall('getInvoice', [
            'txn_id' => '3000009138',
        ]);

        $attempts = 0;
        while ($eventPayload === null && $attempts < 50) {
            $this->client->waitForResponse();
            usleep(100000);
            $attempts++;
        }

        $this->assertNotNull($eventPayload, 'Failed to receive response from MCP');
        $this->assertArrayNotHasKey('error', $eventPayload, 'The MCP server returned an error: ' . json_encode($eventPayload['error'] ?? []));
        $this->assertArrayHasKey('result', $eventPayload);
        $this->assertArrayHasKey('content', $eventPayload['result']);

        $responseText = $eventPayload['result']['content'][0]['text'] ?? '';
        $this->assertNotEmpty($responseText, 'The MCP server did not return any QuickBooks response');
        $this->assertStringContainsString('3000009138', $responseText);
        $this->assertStringContainsString('23.4', $responseText);
        $this->assertStringContainsString('Gelish Morgan Taylor U.K.', $responseText);
    }

    public function validateToolCall(string $toolName, array $payload, ValidationInterface $validation): bool
    {
        foreach ($validation->getSyntaxRules() as $rule) {
            if ($rule->getToolName() === $toolName) {
                $value = $payload[$rule->getArgumentName()] ?? null;
                if (!$rule->isSatisfiedBy($value)) {
                    return false;
                }
            }
        }

        foreach ($validation->getSemanticRules() as $rule) {
            if ($rule->getToolName() === $toolName) {
                $value = $payload[$rule->getArgumentName()] ?? null;
                if (!$rule->isSatisfiedBy($value)) {
                    return false;
                }
            }
        }

        return true;
    }

    protected function tearDown(): void
    {
        if (isset($this->client)) {
            $this->client->disconnect();
        }

        parent::tearDown();
    }
}
