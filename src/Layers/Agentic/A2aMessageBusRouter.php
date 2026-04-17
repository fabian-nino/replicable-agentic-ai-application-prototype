<?php

namespace App\Layers\Agentic;

use App\Layers\Agentic\Registry\A2aCuratedRegistry;
use App\Layers\Saga\SagaExecutionCoordinator;
use App\Layers\Saga\SagaLogEventLabels;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

class A2aMessageBusRouter
{
    public function __construct(
        #[Autowire(service: 'agent.bus.a2a')]
        private readonly MessageBusInterface $messageBus,
        private readonly A2aCuratedRegistry $registry,
        private readonly SagaExecutionCoordinator $sec
    )
    {}

    public function dispatchTask(
        string  $persona,
        string  $taskId,
        string  $goal,
        array   $context = [],
    ): void
    {
        $card = $this->registry->getCardForPersona($persona);
        if ($card === null) {
            throw new \InvalidArgumentException("Unknown A2A agent persona '{$persona}'.");
        }

        $routingClass = $card->routingClass;
        if ($routingClass === null || !class_exists($routingClass)) {
            throw new \RuntimeException("No Messenger routing class is configured for persona '{$persona}'.");
        }

        $this->logRoutingDecision(
            lookupType: 'persona',
            lookupValue: $persona,
            selectedPersona: $persona,
            taskId: $taskId,
            candidates: [$persona],
            routingClass: $routingClass,
            context: $context
        );

        $message = new $routingClass(
            taskId: $taskId,
            goal: $goal,
            context: $context,
        );

        $this->messageBus->dispatch($message);
    }

    private function logRoutingDecision(
        string  $lookupType,
        string  $lookupValue,
        ?string $selectedPersona,
        ?string $taskId,
        array   $candidates,
        ?string $routingClass,
        ?array $context = null,
    ): void
    {
        $this->sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::SUPERVISOR_EXECUTION,
            promptPayload: json_encode([
                'lookup_type' => $lookupType,
                'lookup_value' => $lookupValue,
                'selected_persona' => $selectedPersona,
                'task_id' => $taskId,
                'candidates' => $candidates,
                'routing_class' => $routingClass,
            ]),
            transition: '[A2A Message Bus Router]',
            message: "[A2A Bus] Routing Task: {$taskId} -> {$selectedPersona} -> {$routingClass}. Context: " . json_encode($context)
        );
    }
}