<?php declare(strict_types=1);

namespace App\Layers\Agentic;

use App\Attribute\WorkerAgent;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCapabilities;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCard;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentSkill;
use App\Layers\Agentic\Message\ResearchTaskMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'agent.bus.a2a')]
#[WorkerAgent(
    instruction:
        "You are an autonomous Worker Agent in the MASDR3A architecture. You have access to tools. ",
)]
class ResearcherAgent extends AbstractWorkerAgent
{
    public function getAgentCard(): A2aAgentCard
    {
        return new A2aAgentCard(
            name: 'researcher',
            description: 'Specializes in fetching real-time web data and performing calculations.',
            routingClass: ResearchTaskMessage::class,
            capabilities: new A2aAgentCapabilities(streaming: false, pushNotifications: true),
            skills: [
                new A2aAgentSkill(
                    id: 'hacker-news-scraper',
                    name: 'Hacker News Researcher',
                    description: 'Fetches top stories and comments from the Hacker News front page.',
                    inputModes: ['text/plain']
                ),
                new A2aAgentSkill(
                    id: 'calculator',
                    name: 'Calculator',
                    description: 'Performs mathematical operations on the fetched data.',
                    inputModes: ['text/plain']
                ),
            ]
        );
    }

    public function __invoke(ResearchTaskMessage $message): void
    {
        $this->processTask($message->taskId, $message->goal, $message->context);
    }
}