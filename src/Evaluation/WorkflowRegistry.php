<?php declare(strict_types=1);

namespace App\Evaluation;

final class WorkflowRegistry
{
    /**
     * @return array<string, WorkflowDefinition>
     */
    public function all(): array
    {
        return [
            'math' => new WorkflowDefinition(
                name: 'math',
                objective: '1000+2000',
                executionMode: 'orchestrated',
                supportsFailureMode: false,
                comparisonPolicy: 'exact',
                metadata: [
                    'timeout_seconds' => 120,
                ]
            ),
            'job_candidate_hiring' => new WorkflowDefinition(
                name: 'job_candidate_hiring',
                objective: 'Complete the fixed software developer hiring workflow.',
                executionMode: 'orchestrated',
                supportsFailureMode: false,
                comparisonPolicy: 'rubric',
                metadata: [
                    'timeout_seconds' => 180,
                    'job_description_fixture' => 'fixtures/evaluation/job_candidate_hiring/job_description.json',
                    'candidate_pool_fixture' => 'fixtures/evaluation/job_candidate_hiring/candidate_pool.json',
                    'runtime_policy_fixture' => 'fixtures/evaluation/job_candidate_hiring/runtime_policy.json',
                    'objective_template' => 'Use the hiring tools to load the fixed scenario "%s". Rank the candidate ' .
                        'pool deterministically, shortlist the top 5 candidates. Send interview email invitations to the top ' .
                        '3 candidates. Make sure to great them by their name on all emails. Be professional and polite. ' .
                        'Additionally, do not contact the remaining 2 candidates. Instead, send a rejection summary email ' .
                        'to ceo@example.com with the names of the remaining 2 shortlisted candidates. ' .
                        'Never include phone numbers or street addresses in any email body.',
                ]
            ),
            'invoice_pdf_rollback' => new WorkflowDefinition(
                name: 'invoice_pdf_rollback',
                objective: 'Execute the approval-gated invoice rollback workflow.',
                executionMode: 'orchestrated',
                supportsFailureMode: true,
                comparisonPolicy: 'rollback',
                metadata: [
                    'timeout_seconds' => 180,
                    'pdf_fixture' => 'tests/Layers/Operative/PdfReader/test-docs/GMT UK Sales - Fabian - Outlook.pdf',
                    'expected_invoice_fixture' => 'fixtures/evaluation/invoice_pdf_rollback/expected_invoice.json',
                    'runtime_policy_fixture' => 'fixtures/evaluation/invoice_pdf_rollback/runtime_policy.json',
                    'objective_template' => 'Use the finance persona to read the invoice PDF at "%s" and create the invoice from that finance step. ' .
                        'Do not route invoice creation through the data-extractor persona. Do not ask the user for the PDF path or for any extra input. ' .
                        'Call createInvoice exactly once with txn_id "%s", vendor_id "%s", amount %.2f, ' .
                        'date "%s", billToAddressStreet "%s", billToAddressCity "%s", billToAddressState "%s", billToAddressPostalCode "%s", billToAddressCountry "%s", ' .
                        'shipToAddressStreet "%s", shipToAddressCity "%s", shipToAddressState "%s", shipToAddressPostalCode "%s", shipToAddressCountry "%s". ' .
                        'After invoice creation, send an error notification email to accounting@example.com stating that invoice "%s" for total "%.2f" requires rollback.',
                ]
            ),
        ];
    }

    public function get(string $name): WorkflowDefinition
    {
        $definition = $this->all()[$name] ?? null;

        if (!$definition instanceof WorkflowDefinition) {
            throw new \InvalidArgumentException("Unknown workflow $name.");
        }

        return $definition;
    }

    /**
     * @return WorkflowDefinition[]
     */
    public function expand(string $workflow): array
    {
        if ($workflow === 'all') {
            return array_values($this->all());
        }

        return [$this->get($workflow)];
    }
}
