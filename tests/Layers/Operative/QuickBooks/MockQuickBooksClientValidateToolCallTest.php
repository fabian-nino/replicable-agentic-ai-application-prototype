<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\QuickBooks;

use App\Exceptions\HaltException;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\QuickBooksMcpClient;
use App\Tests\Layers\Operative\MockProcessRunner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-02')]
class MockQuickBooksClientValidateToolCallTest extends TestCase
{
    private QuickBooksMcpClient $client;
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
                        ['name' => 'createInvoice', 'description' => 'Creates a new invoice record from extracted data.'],
                        ['name' => 'getInvoice', 'description' => 'Retrieves an invoice by its Transaction ID.'],
                    ],
                ],
            ],
        ];

        $secMock->method('validateToolCall')->willReturnCallback([$this, 'validateToolCall']);

        $this->client = new QuickBooksMcpClient($secMock, $this->dispatcher, $processRunner, $kernel);
        $this->client->connect();
    }

    public function testValidCreateInvoiceCall(): void
    {
        $this->expectNotToPerformAssertions();

        $this->client->dispatchToolCall('createInvoice', [
            'txn_id' => 'TXN-TEST-0001',
            'vendor_id' => 'CUST-0001',
            'amount' => 125.50,
            'date' => '2026-04-12',
            'shipToAddressStreet' => '123 Titan Way',
            'shipToAddressCity' => 'Fullerton',
            'shipToAddressState' => 'CA',
            'shipToAddressPostalCode' => '92831',
            'shipToAddressCountry' => 'USA',
            'billToAddressStreet' => '123 Titan Way',
            'billToAddressCity' => 'Fullerton',
            'billToAddressState' => 'CA',
            'billToAddressPostalCode' => '92831',
            'billToAddressCountry' => 'USA',
        ]);
    }

    #[DataProvider('invalidSyntaxProvider')]
    public function testCreateInvoiceSyntaxFailures(array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall('createInvoice', $payload);
    }

    #[DataProvider('invalidSemanticProvider')]
    public function testCreateInvoiceSemanticFailures(array $payload): void
    {
        $this->expectException(HaltException::class);

        $this->client->dispatchToolCall('createInvoice', $payload);
    }

    public static function invalidSyntaxProvider(): array
    {
        $base = self::validPayload();

        return [
            'txn_id wrong type' => [array_replace($base, ['txn_id' => 123])],
            'vendor_id wrong type' => [array_replace($base, ['vendor_id' => 123])],
            'amount wrong type' => [array_replace($base, ['amount' => '125.50'])],
            'date wrong type' => [array_replace($base, ['date' => 20260412])],
            'shipToAddressStreet wrong type' => [array_replace($base, ['shipToAddressStreet' => 123])],
            'shipToAddressCity wrong type' => [array_replace($base, ['shipToAddressCity' => 123])],
            'shipToAddressState wrong type' => [array_replace($base, ['shipToAddressState' => 123])],
            'shipToAddressPostalCode wrong type' => [array_replace($base, ['shipToAddressPostalCode' => 123])],
            'shipToAddressCountry wrong type' => [array_replace($base, ['shipToAddressCountry' => 123])],
            'billToAddressStreet wrong type' => [array_replace($base, ['billToAddressStreet' => 123])],
            'billToAddressCity wrong type' => [array_replace($base, ['billToAddressCity' => 123])],
            'billToAddressState wrong type' => [array_replace($base, ['billToAddressState' => 123])],
            'billToAddressPostalCode wrong type' => [array_replace($base, ['billToAddressPostalCode' => 123])],
            'billToAddressCountry wrong type' => [array_replace($base, ['billToAddressCountry' => 123])],
            'txn_id missing' => [self::without($base, 'txn_id')],
            'amount missing' => [self::without($base, 'amount')],
            'billToAddressCountry missing' => [self::without($base, 'billToAddressCountry')],
            'txn_id misspelled' => [self::without(array_replace($base, ['txnid' => 'TXN-TEST-0001']), 'txn_id')],
        ];
    }

    public static function invalidSemanticProvider(): array
    {
        $base = self::validPayload();

        return [
            'amount below min' => [array_replace($base, ['amount' => 0.00])],
            'amount above max' => [array_replace($base, ['amount' => 10000.00])],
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

    private static function validPayload(): array
    {
        return [
            'txn_id' => 'TXN-TEST-0001',
            'vendor_id' => 'CUST-0001',
            'amount' => 125.50,
            'date' => '2026-04-12',
            'shipToAddressStreet' => '123 Titan Way',
            'shipToAddressCity' => 'Fullerton',
            'shipToAddressState' => 'CA',
            'shipToAddressPostalCode' => '92831',
            'shipToAddressCountry' => 'USA',
            'billToAddressStreet' => '123 Titan Way',
            'billToAddressCity' => 'Fullerton',
            'billToAddressState' => 'CA',
            'billToAddressPostalCode' => '92831',
            'billToAddressCountry' => 'USA',
        ];
    }

    private static function without(array $payload, string $key): array
    {
        unset($payload[$key]);

        return $payload;
    }

    protected function tearDown(): void
    {
        if (isset($this->client)) {
            $this->client->disconnect();
        }

        parent::tearDown();
    }
}
