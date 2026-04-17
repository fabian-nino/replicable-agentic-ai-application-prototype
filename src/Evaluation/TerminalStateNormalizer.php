<?php declare(strict_types=1);

namespace App\Evaluation;

final class TerminalStateNormalizer
{
    public function fingerprint(array $payload): string
    {
        return hash('sha256', json_encode($this->normalizeValue($payload), JSON_THROW_ON_ERROR));
    }

    public function normalizeTasks(array $tasks): array
    {
        $normalized = [];

        foreach ($tasks as $task) {
            if (is_object($task)) {
                $task = get_object_vars($task);
            }

            if (!is_array($task)) {
                $normalized[] = $this->normalizeValue($task);
                continue;
            }

            $normalized[] = $this->normalizeValue($task);
        }

        usort($normalized, static function (array $left, array $right): int {
            return strcmp((string) ($left['step_id'] ?? ''), (string) ($right['step_id'] ?? ''));
        });

        return $normalized;
    }

    public function normalizeArtifacts(array $artifacts): array
    {
        $normalized = [];

        foreach ($artifacts as $artifact) {
            if (is_string($artifact)) {
                $normalized[] = trim($artifact);
                continue;
            }

            $normalized[] = $this->normalizeValue($artifact);
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $terminalState
     */
    public function normalizeTerminalState(array $terminalState): array
    {
        if (isset($terminalState['pending_tasks']) && is_array($terminalState['pending_tasks'])) {
            $terminalState['pending_tasks'] = $this->normalizeTasks($terminalState['pending_tasks']);
        }

        if (isset($terminalState['executed_tasks']) && is_array($terminalState['executed_tasks'])) {
            $terminalState['executed_tasks'] = $this->normalizeTasks($terminalState['executed_tasks']);
        }

        if (isset($terminalState['plan_tasks']) && is_array($terminalState['plan_tasks'])) {
            $terminalState['plan_tasks'] = $this->normalizeTasks($terminalState['plan_tasks']);
        }

        if (isset($terminalState['current_artifacts']) && is_array($terminalState['current_artifacts'])) {
            $terminalState['current_artifacts'] = $this->normalizeArtifacts($terminalState['current_artifacts']);
        }

        return $this->normalizeValue($terminalState);
    }

    /**
     * @param array<string, mixed> $artifactSummary
     */
    public function normalizeArtifactSummary(array $artifactSummary): array
    {
        return $this->normalizeValue($artifactSummary);
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function normalizeValue(mixed $value): mixed
    {
        if (is_string($value)) {
            return trim($value);
        }

        if (!is_array($value)) {
            return $value;
        }

        $isList = array_is_list($value);
        $normalized = [];

        foreach ($value as $key => $item) {
            $normalized[$key] = $this->normalizeValue($item);
        }

        if (!$isList) {
            ksort($normalized);
        }

        return $normalized;
    }
}
