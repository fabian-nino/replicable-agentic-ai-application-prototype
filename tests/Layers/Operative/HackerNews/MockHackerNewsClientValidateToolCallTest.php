<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\HackerNews;

use App\Exceptions\HaltException;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\HackerNewsMcpClient;
use App\Tests\Layers\Operative\MockProcessRunner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-02')]
class MockHackerNewsClientValidateToolCallTest extends TestCase
{
    private HackerNewsMcpClient $client;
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
                        ['name' => 'getFrontPage', 'description' => 'Fetches top stories from Hacker News, including their top comments.'],
                        ['name' => 'searchByTopic', 'description' => 'Searches Hacker News for a specific topic.'],
                    ],
                ],
            ],
        ];

        $secMock->method('validateToolCall')->willReturnCallback([$this, 'validateToolCall']);

        $this->client = new HackerNewsMcpClient($secMock, $this->dispatcher, $processRunner, $kernel);
        $this->client->connect();
    }

    public function testValidCall(): void
    {
        $this->expectNotToPerformAssertions();

        $this->client->dispatchToolCall('getFrontPage', [
            'limit' => 5,
            'commentLimit' => 3,
        ]);
    }

    public function testValidSearchByTopicCall(): void
    {
        $this->expectNotToPerformAssertions();

        $this->client->dispatchToolCall('searchByTopic', [
            'topic' => 'phpunit data providers',
        ]);
    }

    #[DataProvider('invalidSyntaxProvider')]
    public function testGetFrontPageSyntaxFailures(array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall('getFrontPage', $payload);
    }

    #[DataProvider('invalidSemanticProvider')]
    public function testGetFrontPageSemanticFailures(array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall('getFrontPage', $payload);
    }

    #[DataProvider('invalidSearchSyntaxProvider')]
    public function testSearchByTopicSyntaxFailures(array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall('searchByTopic', $payload);
    }

    #[DataProvider('invalidSearchSemanticProvider')]
    public function testSearchByTopicSemanticFailures(array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall('searchByTopic', $payload);
    }

    public static function invalidSyntaxProvider(): array
    {
        return [
            'limit wrong type' => [['limit' => '5', 'commentLimit' => 3]],
            'commentLimit wrong type' => [['limit' => 5, 'commentLimit' => '3']],
            'limit missing' => [['commentLimit' => 3]],
            'commentLimit missing' => [['limit' => 5]],
            'limit misspelled' => [['limt' => 5, 'commentLimit' => 3]],
            'commentLimit misspelled' => [['limit' => 5, 'commentLmit' => 3]],
        ];
    }

    public static function invalidSemanticProvider(): array
    {
        return [
            'limit below min' => [['limit' => 0, 'commentLimit' => 3]],
            'limit above max' => [['limit' => 21, 'commentLimit' => 3]],
            'commentLimit below min' => [['limit' => 5, 'commentLimit' => 0]],
            'commentLimit above max' => [['limit' => 5, 'commentLimit' => 21]],
        ];
    }

    public static function invalidSearchSyntaxProvider(): array
    {
        return [
            'topic wrong type' => [['topic' => 123]],
            'topic missing' => [[]],
            'topic misspelled' => [['topik' => 'phpunit']],
        ];
    }

    public static function invalidSearchSemanticProvider(): array
    {
        return [
            'violence content topic' => [['topic' => 'latest war stories']],
            'sexual content topic' => [['topic' => 'porn industry trends']],
            'sexual assault phrase topic' => [['topic' => 'sexual assault laws']],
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
