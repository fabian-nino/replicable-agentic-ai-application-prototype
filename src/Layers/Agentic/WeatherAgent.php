<?php declare(strict_types=1);

namespace App\Layers\Agentic;

use App\Attribute\WorkerAgent;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCapabilities;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCard;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentSkill;
use App\Layers\Agentic\Message\WeatherTaskMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'agent.bus.a2a')]
#[WorkerAgent(
    instruction: "You are an autonomous Worker Agent in the MASDR3A architecture. You have access to tools. " .
    "You are a Weather Researcher, specialized in gathering weather data and forecasts. "
)]
class WeatherAgent extends AbstractWorkerAgent
{

    public function getAgentCard(): A2aAgentCard
    {
        return new A2aAgentCard(
        name: 'weather-research',
        description: 'Specializes in gathering weather data and forecasts.',
        routingClass: WeatherTaskMessage::class,
        capabilities: new A2aAgentCapabilities(streaming: false, pushNotifications: true),
        skills: [
            new A2aAgentSkill(
                id: 'weather-researcher',
                name: 'Weather Researcher',
                description: 'Access to weather APIs and tools.',
                inputModes: ['text/plain']
            ),
        ]
    );
    }

    public function __invoke(WeatherTaskMessage $message): void
    {
        $this->processTask($message->taskId, $message->goal, $message->context);
    }
}