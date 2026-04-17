<?php declare(strict_types=1);

namespace App\Layers\Operative\Event;

use App\Interfaces\SagaExecutionCoordinatorInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: McpErrorEvent::class)]
class McpErrorEventListener
{
    public function __construct(
        private readonly SagaExecutionCoordinatorInterface $sec
    )
    {}

    public function __invoke(McpErrorEvent $event): void
    {
        $this->sec->catchError($event);
    }
}