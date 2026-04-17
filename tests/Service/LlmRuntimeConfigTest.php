<?php declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\LlmRuntimeConfig;
use PHPUnit\Framework\TestCase;

final class LlmRuntimeConfigTest extends TestCase
{
    public function testDefaultsAreReturnedWhenNoOverridesAreApplied(): void
    {
        $config = new LlmRuntimeConfig(
            defaultEndpoint: 'http://localhost:11434/api/chat',
            defaultSupervisorModel: 'gemma4',
            defaultWorkerModel: 'gemma4',
        );

        $this->assertSame('http://localhost:11434/api/chat', $config->getEndpoint());
        $this->assertSame('gemma4', $config->getSupervisorModel());
        $this->assertSame('gemma4', $config->getWorkerModel());
    }

    public function testOverridesCanBeAppliedAndCleared(): void
    {
        $config = new LlmRuntimeConfig(
            defaultEndpoint: 'http://localhost:11434/api/chat',
            defaultSupervisorModel: 'gemma4',
            defaultWorkerModel: 'gemma4',
        );

        $config->applyOverrides(
            endpoint: 'http://localhost:11435/api/chat',
            supervisorModel: 'llama3',
            workerModel: 'qwen3',
        );

        $this->assertSame('http://localhost:11435/api/chat', $config->getEndpoint());
        $this->assertSame('llama3', $config->getSupervisorModel());
        $this->assertSame('qwen3', $config->getWorkerModel());

        $config->clearOverrides();

        $this->assertSame('http://localhost:11434/api/chat', $config->getEndpoint());
        $this->assertSame('gemma4', $config->getSupervisorModel());
        $this->assertSame('gemma4', $config->getWorkerModel());
    }
}
