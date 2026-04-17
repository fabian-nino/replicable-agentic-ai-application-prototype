<?php declare(strict_types=1);

namespace App\Layers\Agentic;

use App\Attribute\WorkerAgent;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCapabilities;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCard;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentSkill;
use App\Layers\Agentic\Message\StoreTaskMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'agent.bus.a2a')]
#[WorkerAgent(
    instruction: "You are an autonomous Worker Agent in the MASDR3A architecture. You have access to tools. " .
    "You are a Data Extraction Agent. Your objective is to parse raw text, identify key entities (specifically " .
    "vendors, dates, and transaction amounts), and return grounded extracted data for downstream agents. " .
    "Do not create invoices, send emails, or trigger bookkeeping tools. Do not invent missing data; use null or fail gracefully if required data is missing."
)]
class StoreAgent extends AbstractWorkerAgent
{
    protected function allowedToolNames(string $goal, array $context): ?array
    {
        return ['extractTextFromPdf'];
    }

    public function getAgentCard(): A2aAgentCard
    {
        return new A2aAgentCard(
            name: 'data-extractor',
            description: 'Specializes in extracting structured JSON data from unstructured text.',
            routingClass: StoreTaskMessage::class,
            capabilities: new A2aAgentCapabilities(streaming: false, pushNotifications: true),
            skills: [
                new A2aAgentSkill(
                    id: 'invoice-parser',
                    name: 'Invoice Data Parser',
                    description: 'Extracts vendor ID, amount, and date from raw text for downstream bookkeeping steps.',
                    inputModes: ['text/plain']
                ),
                new A2aAgentSkill(
                    id: 'store-reporter',
                    name: 'Store Reporter',
                    description: 'Generates a comprehensive report on sales data gathered from invoices in the database, including vendor details, transaction amounts, and dates.',
                    inputModes: ['text/plain']
                ),
            ]
        );
    }

    public function __invoke(StoreTaskMessage $message): void
    {
        $this->processTask($message->taskId, $message->goal, $message->context);
    }
}
