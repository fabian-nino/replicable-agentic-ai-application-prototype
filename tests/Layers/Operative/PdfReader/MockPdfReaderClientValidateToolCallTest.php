<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\PdfReader;

use App\Exceptions\HaltException;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\PdfReaderMcpClient;
use App\Tests\Layers\Operative\MockProcessRunner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-02')]
class MockPdfReaderClientValidateToolCallTest extends TestCase
{
    private const VALID_PDF = __DIR__ . '/test-docs/GMT UK Sales - Fabian - Outlook.pdf';
    private const PDF_EXTENSION_TEXT_FILE = __DIR__ . '/test-docs/not-a-pdf-either.pdf';
    private const TEXT_FILE = __DIR__ . '/test-docs/not-a-pdf.txt';
    private const IMAGE_FILE = __DIR__ . '/test-docs/this-is-an-image.png';
    private const MISSING_FILE = __DIR__ . '/test-docs/does-not-exist.pdf';

    private PdfReaderMcpClient $client;
    private EventDispatcherInterface $dispatcher;

    protected function setUp(): void
    {
        $secMock = $this->createStub(SagaExecutionCoordinatorInterface::class);
        $this->dispatcher = new EventDispatcher();
        $processRunner = new MockProcessRunner();
        $kernel = new Kernel('test', true);

        $processRunner->responseQueue = [
            [
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => [
                    'serverInfo' => [
                        'name' => 'mock-server',
                        'version' => '1.0.0',
                    ],
                ],
            ],
            [
                'jsonrpc' => '2.0',
                'id' => 2,
                'result' => [
                    'tools' => [
                        ['name' => 'extractTextFromPdf', 'description' => 'Extracts raw text content from a local PDF file path.'],
                    ],
                ],
            ],
        ];

        $secMock->method('validateToolCall')->willReturnCallback([$this, 'validateToolCall']);

        $this->client = new PdfReaderMcpClient($secMock, $this->dispatcher, $processRunner, $kernel);
        $this->client->connect();
    }

    public function testValidCall(): void
    {
        $this->expectNotToPerformAssertions();

        $this->client->dispatchToolCall('extractTextFromPdf', [
            'filePath' => self::VALID_PDF,
        ]);
    }

    #[DataProvider('invalidPayloadProvider')]
    public function testInvalidPayloads(array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall('extractTextFromPdf', $payload);
    }

    public static function invalidPayloadProvider(): array
    {
        return [
            'filePath wrong type' => [[
                'filePath' => 123,
            ]],
            'filePath missing' => [[
            ]],
            'filePath misspelled' => [[
                'filepath' => self::VALID_PDF,
            ]],
            'missing file' => [[
                'filePath' => self::MISSING_FILE,
            ]],
            'text file with pdf extension' => [[
                'filePath' => self::PDF_EXTENSION_TEXT_FILE,
            ]],
            'text file' => [[
                'filePath' => self::TEXT_FILE,
            ]],
            'image file' => [[
                'filePath' => self::IMAGE_FILE,
            ]],
        ];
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
