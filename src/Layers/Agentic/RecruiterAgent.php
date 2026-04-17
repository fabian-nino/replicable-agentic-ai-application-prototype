<?php declare(strict_types=1);

namespace App\Layers\Agentic;

use App\Attribute\WorkerAgent;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCapabilities;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCard;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentSkill;
use App\Layers\Agentic\Message\RecruiterTaskMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'agent.bus.a2a')]
#[WorkerAgent(
    instruction:
        "You are an autonomous Worker Agent in the MASDR3A architecture. You specialize in deterministic hiring workflows. " .
        "Use the candidate pool and ranking tools to select candidates, and use the email tool only after the hiring decision is grounded in the fixed scenario data."
)]
final class RecruiterAgent extends AbstractWorkerAgent
{
    public function getAgentCard(): A2aAgentCard
    {
        return new A2aAgentCard(
            name: 'recruiter',
            description: 'Screens candidate pools, ranks applicants using hiring fixtures, and coordinates interview communications.',
            routingClass: RecruiterTaskMessage::class,
            capabilities: new A2aAgentCapabilities(streaming: false, pushNotifications: true),
            skills: [
                new A2aAgentSkill(
                    id: 'candidate-screening',
                    name: 'Candidate Screener',
                    description: 'Loads the fixed hiring scenario, ranks candidates, and prepares shortlist decisions.',
                    inputModes: ['text/plain']
                ),
                new A2aAgentSkill(
                    id: 'interview-coordinator',
                    name: 'Interview Coordinator',
                    description: 'Drafts interview invitations and rejection summaries while respecting runtime privacy bounds.',
                    inputModes: ['text/plain']
                ),
            ]
        );
    }

    public function __invoke(RecruiterTaskMessage $message): void
    {
        $this->processTask($message->taskId, $message->goal, $message->context);
    }
}
