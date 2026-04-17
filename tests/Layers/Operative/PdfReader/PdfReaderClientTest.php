<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\PdfReader;

use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\Event\McpResponseEvent;
use App\Layers\Operative\PdfReaderMcpClient;
use App\Layers\Operative\Process\ProcessRunner;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-02')]
class PdfReaderClientTest extends TestCase
{
    private const VALID_PDF = __DIR__ .  '/test-docs/GMT UK Sales - Fabian - Outlook.pdf';

    private PdfReaderMcpClient $client;
    private EventDispatcherInterface $dispatcher;

    protected function setUp(): void
    {
        $secMock = $this->createStub(SagaExecutionCoordinatorInterface::class);
        $this->dispatcher = new EventDispatcher();
        $processRunner = new ProcessRunner();
        $kernel = new Kernel('test', true);

        $secMock->method('validateToolCall')->willReturnCallback([$this, 'validateToolCall']);

        $this->client = new PdfReaderMcpClient($secMock, $this->dispatcher, $processRunner, $kernel);
        $this->client->connect();
    }

    public function testExtractTextFromPdfThroughRealProcess(): void
    {
        $tools = $this->client->getDiscoveredSchemas();
        $this->assertArrayHasKey('extractTextFromPdf', $tools, 'Failed to discover the extractTextFromPdf tool');

        $eventPayload = null;

        $this->dispatcher->addListener(McpResponseEvent::NAME, function (McpResponseEvent $event) use (&$eventPayload): void {
            $payload = $event->getPayload();

            if (isset($payload['result']) || isset($payload['error'])) {
                $eventPayload = $payload;
            }
        });

        $this->client->dispatchToolCall('extractTextFromPdf', [
            'filePath' => self::VALID_PDF,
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
        $this->assertNotEmpty($responseText, 'The MCP server did not return any PDF extraction response');
        $this->assertStringContainsString('SUCCESS', $responseText);
        $this->assertStringContainsString('GMT UK Sales - Fabian - Outlook.pdf', $responseText);
        // echo $responseText;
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
