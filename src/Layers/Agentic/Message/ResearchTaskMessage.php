<?php declare(strict_types=1);

namespace App\Layers\Agentic\Message;

readonly class ResearchTaskMessage
{
    public function __construct(
        public string $taskId,
        public string $goal,
        public array  $context = []
    ) {}
}