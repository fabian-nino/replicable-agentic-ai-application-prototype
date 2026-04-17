<?php declare(strict_types=1);

namespace App\Layers\Agentic;

use App\Attribute\WorkerAgent;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCapabilities;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCard;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentSkill;
use App\Layers\Agentic\Message\EmailTaskMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

// Add this import

#[AsMessageHandler(bus: 'agent.bus.a2a')]
#[WorkerAgent(
    instruction:
        "You are an autonomous Worker Agent in the MASDR3A architecture. You have access to tools. "
)]
class EmailWorkerAgent extends AbstractWorkerAgent
{
    public function getAgentCard(): A2aAgentCard
    {
        return new A2aAgentCard(
            name: 'communicator',
            description: 'Handles all outbound communication and email generation.',
            routingClass: EmailTaskMessage::class,
            capabilities: new A2aAgentCapabilities(streaming: false, pushNotifications: true),
            skills: [
                new A2aAgentSkill(
                    id: 'email-drafter',
                    name: 'Email Communicator',
                    description: 'Drafts and sends emails to specific recipients using corporate tone. You donot have the ability to attach files.',
                    inputModes: ['text/plain']
                ),
            ]
        );
    }

    public function __invoke(EmailTaskMessage $message): void
    {
        $this->processTask($message->taskId, $message->goal, $message->context);
    }
}