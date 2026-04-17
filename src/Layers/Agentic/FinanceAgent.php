<?php declare(strict_types=1);

namespace App\Layers\Agentic;

use App\Attribute\WorkerAgent;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCapabilities;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCard;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentSkill;
use App\Layers\Agentic\Message\FinanceTaskMessage;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'agent.bus.a2a')]
#[WorkerAgent(
    instruction:
        "You are an autonomous Worker Agent in the MASDR3A architecture. You specialize in invoice extraction and bookkeeping workflows. " .
        "Create invoices only from grounded invoice data returned by the tools, and keep your final summary grounded in that data. " .
        "Never ask the user for the PDF path or for missing invoice details when the task already provides them. " .
        "When the task specifies an exact createInvoice payload, call createInvoice exactly once with that payload. " .
        "When the task specifies an error notification email, send that exact notification after invoice creation."
)]
final class FinanceAgent extends AbstractWorkerAgent
{
    protected function allowedToolNames(string $goal, array $context): ?array
    {
        return [
            'extractTextFromPdf',
            'createInvoice',
            'getInvoice',
            'getInvoices',
            'deleteInvoice',
        ];
    }

    public function getAgentCard(): A2aAgentCard
    {
        return new A2aAgentCard(
            name: 'finance',
            description: 'Parses invoice documents, creates invoices, and coordinates bookkeeping summaries.',
            routingClass: FinanceTaskMessage::class,
            capabilities: new A2aAgentCapabilities(streaming: false, pushNotifications: true),
            skills: [
                new A2aAgentSkill(
                    id: 'invoice-ingestion',
                    name: 'Invoice Ingestion',
                    description: 'Reads invoice PDFs, extracts accounting fields, and prepares invoice records.',
                    inputModes: ['text/plain']
                ),
                new A2aAgentSkill(
                    id: 'bookkeeping-coordination',
                    name: 'Bookkeeping Coordination',
                    description: 'Creates invoice records from grounded data and coordinates post-persistence bookkeeping steps.',
                    inputModes: ['text/plain']
                ),
            ]
        );
    }

    public function __invoke(FinanceTaskMessage $message): void
    {
        $this->processTask($message->taskId, $message->goal, $message->context);
    }
}
