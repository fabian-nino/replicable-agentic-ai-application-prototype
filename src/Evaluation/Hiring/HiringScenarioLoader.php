<?php declare(strict_types=1);

namespace App\Evaluation\Hiring;

final class HiringScenarioLoader
{
    public function __construct(
        private readonly ?string $projectDir = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function loadJobDescription(string $relativePath): array
    {
        return $this->decodeFixture($relativePath);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function loadCandidatePool(string $relativePath): array
    {
        $decoded = $this->decodeFixture($relativePath);

        return is_array($decoded['candidates'] ?? null) ? $decoded['candidates'] : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function loadPolicyTemplate(string $relativePath): array
    {
        return $this->decodeFixture($relativePath);
    }

    private function fixturePath(string $relativePath): string
    {
        $projectDir = $this->projectDir ?? dirname(__DIR__, 3);

        return $projectDir . '/' . ltrim($relativePath, '/');
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeFixture(string $relativePath): array
    {
        $path = $this->fixturePath($relativePath);

        if (!is_file($path)) {
            throw new \RuntimeException("Hiring fixture $path was not found.");
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (!is_array($decoded)) {
            throw new \RuntimeException("Hiring fixture $path did not decode into JSON.");
        }

        return $decoded;
    }
}
