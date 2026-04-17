<?php declare(strict_types=1);

namespace App\Layers\Executive\Event;

use Symfony\Contracts\EventDispatcher\Event;

class TaskCompletedEvent extends Event
{
    public function __construct(
        public readonly string $taskId,
        public readonly string $status,
        public readonly string $artifact
    )
    {}
}