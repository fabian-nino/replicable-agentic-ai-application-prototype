<?php declare(strict_types=1);

namespace App\Tests\System;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('Test-05')]
final class LlmAccessInvariantTest extends TestCase
{
    public function testOnlyApprovedClassesUseTheCentralizedLlmEndpointAccessor(): void
    {
        $srcRoot = dirname(__DIR__, 2) . '/src';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($srcRoot));

        $approvedGetEndpointPaths = [
            '/src/Layers/Executive/SupervisorAgent.php',
            '/src/Layers/Agentic/AbstractWorkerAgent.php',
            '/src/Service/LlmRuntimeConfig.php',
        ];

        $hardcodedEndpointViolations = [];
        $endpointAccessorViolations = [];

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
                continue;
            }

            $path = $fileInfo->getPathname();
            $contents = file_get_contents($path);
            if (!is_string($contents)) {
                self::fail(sprintf('Failed to read %s', $path));
            }

            $relativePath = str_replace(dirname(__DIR__, 2), '', $path);

            if (str_contains($contents, 'localhost:11434/api/chat') && !str_ends_with($relativePath, '/src/Service/LlmRuntimeConfig.php')) {
                $hardcodedEndpointViolations[] = $relativePath;
            }

            if (str_contains($contents, 'getEndpoint()') && !in_array($relativePath, $approvedGetEndpointPaths, true)) {
                $endpointAccessorViolations[] = $relativePath;
            }
        }

        $this->assertSame([], $hardcodedEndpointViolations, 'Hardcoded LLM endpoint usage must remain centralized.');
        $this->assertSame([], $endpointAccessorViolations, 'Only approved LLM caller classes may use the endpoint accessor directly.');
    }
}
