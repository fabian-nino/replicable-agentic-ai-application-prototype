<?php declare(strict_types=1);

namespace App\Interfaces;

interface RuntimeValidationPolicyEvaluatorInterface
{
    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $runtimeContext
     * @return array{allowed: bool, reason: string|null, matched_rule: string|null}
     */
    public function evaluate(string $toolName, array $payload, array $runtimeContext): array;
}
