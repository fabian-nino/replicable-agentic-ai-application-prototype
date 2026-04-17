<?php declare(strict_types=1);

namespace App\Tests\Layers\Operative\Weather;

use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Interfaces\ValidationInterface;
use App\Kernel;
use App\Layers\Operative\Event\McpResponseEvent;
use App\Layers\Operative\Process\ProcessRunner;
use App\Layers\Operative\WeatherClient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-02')]
class WeatherClientTest extends TestCase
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

   public function testGetCurrentWeather(): void
   {

       $tools = $this->client->getDiscoveredSchemas();
       $this->assertNotEmpty($tools, 'Failed to discover tools');

       $eventPayload = null;

       $this->dispatcher->addListener(McpResponseEvent::NAME, function(McpResponseEvent $event) use(&$eventPayload) {
           $payload = $event->getPayload();

           if (isset($payload['result']) || isset($payload['error'])) {
               $eventPayload = $payload;
           }
       });

       $this->client->dispatchToolCall('get-forecast', [
           'latitude' => 33.886438,
           'longitude' => -117.885857,
       ]);

       $attempts = 0;
       while (is_null($eventPayload) && $attempts < 50) {
           $this->client->waitForResponse();
           usleep(100000);
           $attempts++;
       }

       $this->assertNotNull($eventPayload, 'Failed to receive response from MCP');

       $this->assertArrayNotHasKey('error', $eventPayload, 'The MCP Server returned an error: ' . json_encode($capturedPayload['error'] ?? ''));

       $this->assertArrayHasKey('result', $eventPayload);

       $this->assertArrayHasKey('content', $eventPayload['result']);

       $weatherText = $eventPayload['result']['content'][0]['text'] ?? '';
       $this->assertNotEmpty($weatherText, 'The MCP Server did not return any weather information');
       $this->assertStringContainsString('F', $weatherText, 'Farenheit temperature not found in the weather response:');

       // echo "Weather: $weatherText\n";
   }

    function validateToolCall (string $toolName, array $payload, ValidationInterface $validation) {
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

   public function tearDown(): void
   {
       if (isset($this->client)) {
           $this->client->disconnect();
       }

       parent::tearDown();
   }
}
