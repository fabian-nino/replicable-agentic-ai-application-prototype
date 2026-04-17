<?php declare(strict_types=1);

namespace App\Evaluation;

use App\Entity\EvaluationExecution;
use App\Entity\EvaluationRun;
use Symfony\Component\Process\Process;

final class ReviewPackageExporter
{
    private readonly string $baseDirectory;

    public function __construct(?string $baseDirectory = null)
    {
        $this->baseDirectory = $baseDirectory ?? dirname(__DIR__, 2) . '/var/evaluation/reports';
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, mixed> $runtimeContext
     * @param array<string, mixed> $terminalState
     * @param array<string, mixed> $artifactSummary
     * @param array<int, array<string, mixed>> $shadowLogs
     * @param array<int, array<string, mixed>> $emails
     * @param array<int, array<string, mixed>> $compensationEntries
     * @param list<string> $fixturePaths
     */
    public function export(
        EvaluationRun $run,
        EvaluationExecution $execution,
        array $manifest,
        array $runtimeContext,
        array $terminalState,
        array $artifactSummary,
        array $shadowLogs,
        array $emails,
        array $compensationEntries,
        array $fixturePaths,
    ): string {
        $runId = $run->getRunId()?->toString() ?? 'unknown-run';
        $executionId = $execution->getExecutionId()?->toString() ?? 'unknown-execution';
        $directory = rtrim($this->baseDirectory, '/') . "/$runId/" . round($execution->getOrdinalPosition(), 3) . "-$executionId";

        $this->ensureDirectory($directory);
        $fixturesDirectory = $directory . '/fixtures';
        $this->ensureDirectory($fixturesDirectory);

        $fixtureHashes = [];
        foreach ($fixturePaths as $fixturePath) {
            $absolutePath = $this->absoluteFixturePath($fixturePath);
            if (!is_file($absolutePath)) {
                continue;
            }

            $targetPath = $fixturesDirectory . '/' . basename($absolutePath);
            copy($absolutePath, $targetPath);
            $fixtureHashes[$fixturePath] = hash_file('sha256', $absolutePath);
        }

        $this->writeJson($directory . '/runtime_validation_policy.json', $runtimeContext['validation_policy'] ?? []);
        $this->writeJson($directory . '/terminal_state.json', $terminalState);
        $this->writeJson($directory . '/artifact_summary.json', $artifactSummary);
        $this->writeJson($directory . '/shadow_log.json', $shadowLogs);
        $this->writeJson($directory . '/sent_email_excerpts.json', $emails);
        $this->writeJson($directory . '/compensation_journal.json', $compensationEntries);

        $manifest['git_commit'] = $manifest['git_commit'] ?? $this->resolveGitCommit();
        $manifest['fixture_hashes'] = $fixtureHashes;
        $manifest['review_package_path'] = $directory;

        $manifestPath = $directory . '/manifest.json';
        $this->writeJson($manifestPath, $manifest);

        $this->appendJsonLine(
            dirname($directory) . '/per_run.jsonl',
            [
                'execution_id' => $executionId,
                'ordinal' => $execution->getOrdinalPosition(),
                'workflow' => $execution->getWorkflow(),
                'model_slot' => $execution->getModelSlot(),
                'execution_status' => $execution->getExecutionStatus(),
                'user_goal_status' => $execution->getUserGoalStatus(),
                'review_package_path' => $directory,
                'primary_metric_name' => $artifactSummary['evaluation']['primary_metric_name'] ?? null,
                'primary_metric_pass' => $artifactSummary['evaluation']['primary_metric_pass'] ?? null,
                'timeout_flag' => $artifactSummary['execution_meta']['timeout_flag'] ?? false,
                'runtime_ms' => $artifactSummary['execution_meta']['runtime_ms'] ?? null,
                'metrics' => $artifactSummary['evaluation']['metrics'] ?? [],
            ]
        );

        return $directory;
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !mkdir($concurrentDirectory = $directory, 0777, true) && !is_dir($concurrentDirectory)) {
            throw new \RuntimeException("Unable to create review package directory $directory");
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function writeJson(string $path, array $payload): void
    {
        file_put_contents($path, json_encode($this->normalizeForJson($payload), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function appendJsonLine(string $path, array $payload): void
    {
        file_put_contents($path, json_encode($this->normalizeForJson($payload), JSON_THROW_ON_ERROR) . PHP_EOL, FILE_APPEND);
    }

    private function absoluteFixturePath(string $fixturePath): string
    {
        $projectDir = dirname(__DIR__, 2);

        return $projectDir . '/' . ltrim($fixturePath, '/');
    }

    private function resolveGitCommit(): ?string
    {
        $projectDir = dirname(__DIR__, 2);
        $process = new Process(['git', 'rev-parse', 'HEAD'], $projectDir);
        $process->run();

        if ($process->getExitCode() !== 0) {
            return null;
        }

        $output = trim($process->getOutput());

        return $output !== '' ? $output : null;
    }

    private function normalizeForJson(mixed $value): mixed
    {
        if (is_array($value)) {
            $normalized = [];
            foreach ($value as $key => $item) {
                $normalized[$key] = $this->normalizeForJson($item);
            }

            return $normalized;
        }

        if (!is_string($value)) {
            return $value;
        }

        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        if (strlen($value) === 16) {
            try {
                return \Symfony\Component\Uid\Uuid::fromBinary($value)->toRfc4122();
            } catch (\Throwable) {
            }
        }

        $converted = @mb_convert_encoding($value, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
        if (is_string($converted) && mb_check_encoding($converted, 'UTF-8')) {
            return $converted;
        }

        return '[binary:' . bin2hex($value) . ']';
    }
}
