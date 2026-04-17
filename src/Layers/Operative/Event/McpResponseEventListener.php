<?php declare(strict_types=1);

namespace App\Layers\Operative\Event;

use App\Interfaces\SagaExecutionCoordinatorInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener(event: McpResponseEvent::class)]
class McpResponseEventListener
{
    public function __construct(
        private readonly SagaExecutionCoordinatorInterface $sec
    )
    {}

    public function __invoke(McpResponseEvent $event): void
    {
       $this->sec->catchResponse($event);
    }
}