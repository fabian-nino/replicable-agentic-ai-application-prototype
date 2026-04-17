<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative;

use App\Exceptions\HaltException;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\CalculatorMcpClient;
use App\Layers\Operative\EmailMcpClient;
use App\Layers\Operative\HackerNewsMcpClient;
use App\Layers\Operative\PdfReaderMcpClient;
use App\Layers\Operative\QuickBooksMcpClient;
use App\Layers\Operative\WeatherClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class ValidationDispatchInvariantTest extends TestCase
{
    #[DataProvider('clientPayloadProvider')]
    public function testInvalidPayloadsDoNotDispatchToolCalls(string $clientClass, array $tools, string $toolName, array $validPayload, array $invalidPayload): void
    {
        $client = $this->bootClient($clientClass, $tools);

        try {
            $client->dispatchToolCall($toolName, $validPayload);
            $this->assertCount(4, $this->getRunner($clientClass)->writtenPayloads);
            $this->assertSame('tools/call', $this->getRunner($clientClass)->writtenPayloads[3]['method']);

            $this->expectException(HaltException::class);
            $client->dispatchToolCall($toolName, $invalidPayload);
        } finally {
            $this->assertCount(4, $this->getRunner($clientClass)->writtenPayloads);
            $client->disconnect();
        }
    }

    public static function clientPayloadProvider(): array
    {
        $pdfPath = dirname(__DIR__) . '/Operative/PdfReader/test-docs/GMT UK Sales - Fabian - Outlook.pdf';

        return [
            'calculator' => [CalculatorMcpClient::class, [['name' => 'add']], 'add', ['a' => 2, 'b' => 3], ['a' => '2', 'b' => 3]],
            'email' => [EmailMcpClient::class, [['name' => 'sendEmail']], 'sendEmail', ['to' => 'a@example.com', 'subject' => 'Hi', 'body' => 'Body'], ['to' => 'a@example.com', 'subject' => 'Hi']],
            'hackernews' => [HackerNewsMcpClient::class, [['name' => 'getFrontPage']], 'getFrontPage', ['limit' => 1, 'commentLimit' => 1], ['limit' => '1', 'commentLimit' => 1]],
            'pdf' => [PdfReaderMcpClient::class, [['name' => 'extractTextFromPdf']], 'extractTextFromPdf', ['filePath' => $pdfPath], ['filePath' => dirname(__DIR__) . '/Operative/PdfReader/test-docs/not-a-pdf.txt']],
            'quickbooks' => [QuickBooksMcpClient::class, [['name' => 'createCustomer']], 'createCustomer', ['list_id' => 'L1', 'name' => 'N', 'company_name' => 'C', 'email' => 'e@example.com'], ['list_id' => 1, 'name' => 'N', 'company_name' => 'C', 'email' => 'e@example.com']],
            'weather' => [WeatherClient::class, [['name' => 'get-forecast']], 'get-forecast', ['latitude' => 33.9, 'longitude' => -117.9], ['latitude' => '33.9', 'longitude' => -117.9]],
        ];
    }

    /** @var array<class-string, MockProcessRunner> */
    private array $runners = [];

    /**
     * @param class-string $clientClass
     * @param array<int, array<string, mixed>> $tools
     */
    private function bootClient(string $clientClass, array $tools): object
    {
        $runner = new MockProcessRunner();
        $runner->responseQueue = [
            ['jsonrpc' => '2.0', 'id' => 1, 'result' => ['serverInfo' => ['name' => 'mock-server', 'version' => '1.0.0']]],
            ['jsonrpc' => '2.0', 'id' => 2, 'result' => ['tools' => $tools]],
        ];

        $this->runners[$clientClass] = $runner;

        $secMock = $this->createStub(SagaExecutionCoordinatorInterface::class);
        $secMock->method('validateToolCall')->willReturnCallback([$this, 'validateToolCall']);

        $client = new $clientClass($secMock, new EventDispatcher(), $runner, new Kernel('test', true));
        $client->connect();

        return $client;
    }

    /**
     * @param class-string $clientClass
     */
    private function getRunner(string $clientClass): MockProcessRunner
    {
        return $this->runners[$clientClass];
    }

    public function validateToolCall(string $toolName, array $payload, ValidationInterface $validation): bool
    {
        foreach ($validation->getSyntaxRules() as $rule) {
            if ($rule->getToolName() === $toolName && !$rule->isSatisfiedBy($payload[$rule->getArgumentName()] ?? null)) {
                return false;
            }
        }

        foreach ($validation->getSemanticRules() as $rule) {
            if ($rule->getToolName() === $toolName && !$rule->isSatisfiedBy($payload[$rule->getArgumentName()] ?? null)) {
                return false;
            }
        }

        return true;
    }
}
