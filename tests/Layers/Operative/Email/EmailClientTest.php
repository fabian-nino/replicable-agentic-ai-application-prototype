<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\Email;

use App\Exceptions\HaltException;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\EmailMcpClient;
use App\Layers\Operative\Event\McpResponseEvent;
use App\Layers\Operative\Process\ProcessRunner;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-02')]
class EmailClientTest extends TestCase
{
    private EmailMcpClient $client;
    private EventDispatcherInterface $dispatcher;
    private string $emailLogPath;

    protected function setUp(): void
    {
        $secMock = $this->createStub(SagaExecutionCoordinatorInterface::class);
        $this->dispatcher = new EventDispatcher();
        $processRunner = new ProcessRunner();
        $kernel = new Kernel('test', true);
        $this->emailLogPath = dirname(__DIR__, 4) . '/var/log/sent_emails.log';

        $secMock->method('validateToolCall')->willReturnCallback([$this, 'validateToolCall']);

        $this->client = new EmailMcpClient($secMock, $this->dispatcher, $processRunner, $kernel);
        $this->client->connect();

        if (file_exists($this->emailLogPath)) {
            unlink($this->emailLogPath);
        }
    }

    public function testSendMockEmailThroughRealProcess(): void
    {
        $tools = $this->client->getDiscoveredSchemas();
        $this->assertArrayHasKey('sendEmail', $tools, 'Failed to discover the sendEmail tool');

        $eventPayload = null;

        $this->dispatcher->addListener(McpResponseEvent::NAME, function (McpResponseEvent $event) use (&$eventPayload): void {
            $payload = $event->getPayload();

            if (isset($payload['result']) || isset($payload['error'])) {
                $eventPayload = $payload;
            }
        });

        $this->client->dispatchToolCall('sendEmail', [
            'to' => 'mock.recipient@example.test',
            'subject' => 'Mock Subject',
            'body' => 'Hello from the EmailClientTest mock payload.',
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
        $this->assertNotEmpty($responseText, 'The MCP server did not return any email response');
        $this->assertStringContainsString('SUCCESS', $responseText);
        $this->assertStringContainsString('mock.recipient@example.test', $responseText);

        $this->assertFileExists($this->emailLogPath, 'The email log file was not created');

        $logContents = file_get_contents($this->emailLogPath);
        $this->assertIsString($logContents);
        $this->assertStringContainsString('TO: mock.recipient@example.test', $logContents);
        $this->assertStringContainsString('SUBJECT: Mock Subject', $logContents);
        $this->assertStringContainsString('Hello from the EmailClientTest mock payload.', $logContents);
    }

    public function testRejectsAttachmentLanguageDuringValidation(): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall('sendEmail', [
            'to' => 'mock.recipient@example.test',
            'subject' => 'Invalid Mock Subject',
            'body' => 'Please see the attachment for more details.',
        ]);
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
