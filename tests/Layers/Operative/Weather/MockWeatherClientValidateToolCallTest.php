<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\Weather;

use App\Exceptions\HaltException;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\Process\ProcessRunner;
use App\Layers\Operative\WeatherClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-02')]
class MockWeatherClientValidateToolCallTest extends TestCase
{
    private WeatherClient $client;
    private EventDispatcherInterface $dispatcher;

    public function setUp(): void
    {
        $secMock = $this->createStub(SagaExecutionCoordinatorInterface::class);
        $this->dispatcher = new EventDispatcher();
        $processRunner = new ProcessRunner();
        $kernel = new Kernel('test', true);

        $secMock->method('validateToolCall')->willReturnCallback([$this, 'validateToolCall']);

        $this->client = new WeatherClient($secMock, $this->dispatcher, $processRunner, $kernel);
        $this->client->connect();
    }

    public function testValidCall(): void
    {
        $this->expectNotToPerformAssertions();

        $this->client->dispatchToolCall('get-forecast', [
            'latitude' => 33.886438,
            'longitude' => -117.885857,
        ]);
    }

    #[DataProvider('invalidPayloadProvider')]
    public function testInvalidPayloads(array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall('get-forecast', $payload);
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

    public static function invalidPayloadProvider(): array
    {
        return [
            'wrong type latitude' => [[
                'latitude' => '33.886438',
                'longitude' => -117.885857,
            ]],
            'misspelled latitude label' => [[
                'latitue' => 33.886438,
                'longitude' => -117.885857,
            ]],
            'missing latitude label' => [[
                'longitude' => -117.885857,
            ]],
            'given city instead of coordinates' => [[
                'city' => 'Fulerton, CA',
            ]],
        ];
    }
}
