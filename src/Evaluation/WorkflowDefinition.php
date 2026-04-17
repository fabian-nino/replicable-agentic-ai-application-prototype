<?php declare(strict_types=1);

namespace App\Evaluation;

final readonly class WorkflowDefinition
{
    public function __construct(
        public string $name,
        public string $objective,
        public string $executionMode,
        public bool $supportsFailureMode,
        public string $comparisonPolicy,
        /** @var array<string, mixed> */
        public array $metadata = [],
    ) {}
}
