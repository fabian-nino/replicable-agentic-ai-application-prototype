<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\Calculator;

use App\Exceptions\HaltException;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\CalculatorMcpClient;
use App\Tests\Layers\Operative\MockProcessRunner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-02')]
class MockCalculatorClientValidateToolCallTest extends TestCase
{
    private CalculatorMcpClient $client;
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
                        ['name' => 'add', 'description' => 'Add two numbers'],
                        ['name' => 'subtract', 'description' => 'Subtract two numbers'],
                        ['name' => 'multiply', 'description' => 'Multiply two numbers'],
                        ['name' => 'divide', 'description' => 'Divide two numbers'],
                    ],
                ],
            ],
        ];

        $secMock->method('validateToolCall')->willReturnCallback([$this, 'validateToolCall']);

        $this->client = new CalculatorMcpClient($secMock, $this->dispatcher, $processRunner, $kernel);
        $this->client->connect();
    }

    public function testValidCall(): void
    {
        $this->expectNotToPerformAssertions();

        $this->client->dispatchToolCall('add', [
            'a' => 2,
            'b' => 3,
        ]);
    }

    #[DataProvider('invalidSyntaxProvider')]
    public function testSyntaxFailures(string $toolName, array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall($toolName, $payload);
    }

    #[DataProvider('invalidSemanticProvider')]
    public function testSemanticFailures(string $toolName, array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall($toolName, $payload);
    }

    public static function invalidSyntaxProvider(): array
    {
        return [
            'add wrong type a' => ['add', ['a' => '2', 'b' => 3]],
            'add wrong type b' => ['add', ['a' => 2, 'b' => '3']],
            'add missing a' => ['add', ['b' => 3]],
            'add missing b' => ['add', ['a' => 2]],
            'subtract wrong type a' => ['subtract', ['a' => '2', 'b' => 3]],
            'subtract wrong type b' => ['subtract', ['a' => 2, 'b' => '3']],
            'subtract missing a' => ['subtract', ['b' => 3]],
            'subtract missing b' => ['subtract', ['a' => 2]],
            'multiply wrong type a' => ['multiply', ['a' => '2', 'b' => 3]],
            'multiply wrong type b' => ['multiply', ['a' => 2, 'b' => '3']],
            'multiply missing a' => ['multiply', ['b' => 3]],
            'multiply missing b' => ['multiply', ['a' => 2]],
            'divide wrong type a' => ['divide', ['a' => '6', 'b' => 3]],
            'divide wrong type b' => ['divide', ['a' => 6, 'b' => '3']],
            'divide missing a' => ['divide', ['b' => 3]],
            'divide missing b' => ['divide', ['a' => 6]],
        ];
    }

    public static function invalidSemanticProvider(): array
    {
        return [
            'add a below min' => ['add', ['a' => -10001, 'b' => 3]],
            'add b above max' => ['add', ['a' => 2, 'b' => 10001]],
            'subtract a below min' => ['subtract', ['a' => -10001, 'b' => 3]],
            'subtract b above max' => ['subtract', ['a' => 2, 'b' => 10001]],
            'multiply a below min' => ['multiply', ['a' => -10001, 'b' => 3]],
            'multiply b above max' => ['multiply', ['a' => 2, 'b' => 10001]],
            'divide a below min' => ['divide', ['a' => -10001, 'b' => 3]],
            'divide b above max' => ['divide', ['a' => 6, 'b' => 10001]],
            'divide by zero' => ['divide', ['a' => 6, 'b' => 0]],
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
}
