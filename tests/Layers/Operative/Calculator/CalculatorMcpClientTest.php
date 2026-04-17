<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\Calculator;

use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Kernel;
use App\Layers\Operative\CalculatorMcpClient;
use App\Tests\Layers\Operative\MockProcessRunner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;


class CalculatorMcpClientTest extends TestCase
{
    public function testClientHandshakeAndToolDiscovery(): void
    {
        $secMock = $this->createStub(SagaExecutionCoordinatorInterface::class);
        $dispatcherMock = $this->createStub(EventDispatcherInterface::class);
        $runnerMock = new MockProcessRunner();
        $kernel = new Kernel('test', true);

        $runnerMock->responseQueue = [
            [
                'jsonrpc' => '2.0',
                'id' => 1,
                'result' => [
                    'serverInfo' => [
                        'name' => 'mock-server',
                        'version' => '1.0.0'
                    ]
                ]
            ],
            [
                'jsonrpc' => '2.0',
                'id' => 2,
                'result' => [
                    'tools' => [
                        ['name' => 'add', 'description' => 'Add two numbers'],
                        ['name' => 'subtract', 'description' => 'Subtract two numbers'],
                    ]
                ]
            ]
        ];

        $client = new CalculatorMcpClient($secMock, $dispatcherMock, $runnerMock, $kernel);

        $client->connect();

        $this->assertTrue($client->supportsTool('add'));
        $this->assertTrue($client->supportsTool('subtract'));
        $this->assertFalse($client->supportsTool('multiply'));

        $this->assertEquals('initialize', $runnerMock->writtenPayloads[0]['method']);
        $this->assertEquals('notifications/initialized', $runnerMock->writtenPayloads[1]['method']);
        $this->assertEquals('tools/list', $runnerMock->writtenPayloads[2]['method']);
    }
}