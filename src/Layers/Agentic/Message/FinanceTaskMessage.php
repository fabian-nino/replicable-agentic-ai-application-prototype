<?php declare(strict_types=1);

namespace App\Layers\Agentic\Message;

readonly class FinanceTaskMessage
{
    public function __construct(
        public string $taskId,
        public string $goal,
        public array $context = []
    ) {}
}
