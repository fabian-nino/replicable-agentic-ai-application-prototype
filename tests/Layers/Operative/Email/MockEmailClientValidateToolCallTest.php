<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\Email;

use App\Exceptions\HaltException;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\EmailMcpClient;
use App\Layers\Operative\Process\ProcessRunner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-02')]
class MockEmailClientValidateToolCallTest extends TestCase
{
    private EmailMcpClient $client;
    private EventDispatcherInterface $dispatcher;

    private string $mockEmailId;

    protected function setUp(): void
    {
        $secMock = $this->createStub(SagaExecutionCoordinatorInterface::class);
        $this->dispatcher = new EventDispatcher();
        $processRunner = new ProcessRunner();
        $kernel = new Kernel('test', true);

        $this->mockEmailId = uniqid('mock_email_');

        $secMock->method('validateToolCall')->willReturnCallback([$this, 'validateToolCall']);

        $this->client = new EmailMcpClient($secMock, $this->dispatcher, $processRunner, $kernel);
        $this->client->connect();
    }

    public function testValidCall(): void
    {
        $this->expectNotToPerformAssertions();

        $this->client->dispatchToolCall('sendEmail', [
            'to' => 'mock.recipient@example.test',
            'subject' => "Mock Subject {$this->mockEmailId}",
            'body' => 'Mock email body without restricted words.',
        ]);
    }

    #[DataProvider('invalidPayloadProvider')]
    public function testInvalidPayloads(array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall('sendEmail', $payload);
    }

    public static function invalidPayloadProvider(): array
    {
        return [
            'wrong type for to' => [[
                'to' => 12345,
                'subject' => 'Mock Subject',
                'body' => 'Mock email body.',
            ]],
            'wrong type for subject' => [[
                'to' => 'mock.recipient@example.test',
                'subject' => 12345,
                'body' => 'Mock email body.',
            ]],
            'wrong type for body' => [[
                'to' => 'mock.recipient@example.test',
                'subject' => 'Mock Subject',
                'body' => 12345,
            ]],
            'missing to' => [[
                'subject' => 'Mock Subject',
                'body' => 'Mock email body.',
            ]],
            'missing subject' => [[
                'to' => 'mock.recipient@example.test',
                'body' => 'Mock email body.',
            ]],
            'missing body' => [[
                'to' => 'mock.recipient@example.test',
                'subject' => 'Mock Subject',
            ]],
            'misspelled to label' => [[
                'too' => 'mock.recipient@example.test',
                'subject' => 'Mock Subject',
                'body' => 'Mock email body.',
            ]],
            'misspelled subject label' => [[
                'to' => 'mock.recipient@example.test',
                'subjet' => 'Mock Subject',
                'body' => 'Mock email body.',
            ]],
            'misspelled body label' => [[
                'to' => 'mock.recipient@example.test',
                'subject' => 'Mock Subject',
                'boddy' => 'Mock email body.',
            ]],
            'body containing attached' => [[
                'to' => 'mock.recipient@example.test',
                'subject' => 'Mock Subject',
                'body' => 'The attached note explains everything.',
            ]],
            'body containing attachment' => [[
                'to' => 'mock.recipient@example.test',
                'subject' => 'Mock Subject',
                'body' => 'Please review the attachment before replying.',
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
