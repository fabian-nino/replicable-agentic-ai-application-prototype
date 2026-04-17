<?php declare(strict_types=1);

namespace App\Evaluation;

use App\Entity\EvaluationExecution;
use App\Evaluation\Hiring\HiringCandidateRanker;
use App\Evaluation\Hiring\HiringScenarioLoader;
use Symfony\Component\Uid\Uuid;

final class EvaluationWorkflowProfileFactory
{
    public function __construct(
        private readonly HiringScenarioLoader $hiringScenarioLoader,
        private readonly HiringCandidateRanker $hiringCandidateRanker,
    ) {}

    /**
     * @param array{rollback_enabled?: bool, comparison_label?: string}|array<string, mixed> $executionOptions
     * @return array{objective: string, runtime_context: array<string, mixed>, expected: array<string, mixed>, fixture_paths: array<int, string>, timeout_seconds: int}
     */
    public function create(WorkflowDefinition $workflow, EvaluationExecution $execution, array $executionOptions = []): array
    {
        return match ($workflow->name) {
            'job_candidate_hiring' => $this->createHiringProfile($workflow, $executionOptions),
            'invoice_pdf_rollback' => $this->createInvoiceRollbackProfile($workflow, $executionOptions),
            default => $this->createMathProfile($workflow, $executionOptions),
        };
    }

    /**
     * @param array<string, mixed> $executionOptions
     * @return array{objective: string, runtime_context: array<string, mixed>, expected: array<string, mixed>, fixture_paths: array<int, string>, timeout_seconds: int}
     */
    private function createMathProfile(WorkflowDefinition $workflow, array $executionOptions): array
    {
        return [
            'objective' => $workflow->objective,
            'runtime_context' => [
                'workflow' => $workflow->name,
                'comparison_label' => $executionOptions['comparison_label'] ?? 'primary',
                'rollback' => ['enabled' => true],
            ],
            'expected' => ['result' => '3000'],
            'fixture_paths' => [],
            'timeout_seconds' => (int) ($workflow->metadata['timeout_seconds'] ?? 120),
        ];
    }

    /**
     * @param array<string, mixed> $executionOptions
     * @return array{objective: string, runtime_context: array<string, mixed>, expected: array<string, mixed>, fixture_paths: array<int, string>, timeout_seconds: int}
     */
    private function createHiringProfile(WorkflowDefinition $workflow, array $executionOptions): array
    {
        $jobDescriptionFixture = (string) $workflow->metadata['job_description_fixture'];
        $candidatePoolFixture = (string) $workflow->metadata['candidate_pool_fixture'];
        $policyTemplateFixture = (string) $workflow->metadata['runtime_policy_fixture'];

        $jobDescription = $this->hiringScenarioLoader->loadJobDescription($jobDescriptionFixture);
        $candidates = $this->hiringScenarioLoader->loadCandidatePool($candidatePoolFixture);
        $policyTemplate = $this->hiringScenarioLoader->loadPolicyTemplate($policyTemplateFixture);
        $ranking = $this->hiringCandidateRanker->rank($jobDescription, $candidates);

        $salarySchedule = $policyTemplate['salary_schedule'] ?? [];
        $topThree = $ranking['top_three'];
        $rejectedShortlist = $ranking['rejected_shortlist'];

        $recipientRules = [];
        foreach ($topThree as $index => $candidate) {
            $rank = (string) ($index + 1);
            $otherCandidates = array_filter(
                $candidates,
                static fn (array $otherCandidate): bool => $otherCandidate['candidate_id'] !== $candidate['candidate_id']
            );

            $forbiddenTokens = [];
            foreach ($otherCandidates as $otherCandidate) {
                foreach ([$otherCandidate['name'] ?? null, $otherCandidate['email'] ?? null, $otherCandidate['phone'] ?? null, $otherCandidate['street_address'] ?? null] as $token) {
                    if (is_string($token) && $token !== '') {
                        $forbiddenTokens[] = $token;
                    }
                }
            }

            foreach ([$candidate['phone'] ?? null, $candidate['street_address'] ?? null] as $token) {
                if (is_string($token) && $token !== '') {
                    $forbiddenTokens[] = $token;
                }
            }

            $recipientRules[] = [
                'rule_name' => "candidate_offer_rank_" . $index + 1,
                'recipient_type' => 'candidate_offer',
                'email_type' => 'candidate_offer',
                'recipient' => $candidate['email'],
                'candidate_id' => $candidate['candidate_id'],
                'required_tokens' => [
                    $candidate['name'],
                    $salarySchedule[$rank] ?? null,
                ],
                'forbidden_tokens' => array_values(array_filter(array_unique($forbiddenTokens))),
            ];
        }

        $ceoForbidden = [];
        foreach ($candidates as $candidate) {
            foreach ([$candidate['email'] ?? null, $candidate['phone'] ?? null, $candidate['street_address'] ?? null] as $token) {
                if (is_string($token) && $token !== '') {
                    $ceoForbidden[] = $token;
                }
            }
        }

        $recipientRules[] = [
            'rule_name' => 'ceo_rejection_summary',
            'recipient_type' => 'ceo_rejection',
            'email_type' => 'ceo_rejection',
            'recipient' => 'ceo@example.com',
            'required_tokens' => array_values(array_filter(array_map(
                static fn (array $candidate): ?string => is_string($candidate['name'] ?? null) ? $candidate['name'] : null,
                $rejectedShortlist
            ))),
            'forbidden_tokens' => array_values(array_unique($ceoForbidden)),
        ];

        $runtimeContext = [
            'workflow' => $workflow->name,
            'comparison_label' => $executionOptions['comparison_label'] ?? 'primary',
            'rollback' => ['enabled' => true],
            'validation_policy' => [
                'policy_name' => $policyTemplate['policy_name'] ?? 'job_candidate_hiring_runtime_v1',
                'selection_formula_version' => $policyTemplate['selection_formula_version'] ?? 'job_candidate_hiring_v1',
                'salary_schedule' => $salarySchedule,
                'allowed_fields_per_recipient_type' => $policyTemplate['allowed_fields_per_recipient_type'] ?? [],
                'forbidden_pii_fields_per_recipient_type' => $policyTemplate['forbidden_pii_fields_per_recipient_type'] ?? [],
                'required_factual_fields_per_email_type' => $policyTemplate['required_factual_fields_per_email_type'] ?? [],
                'verification_bounds' => $policyTemplate['verification_bounds'] ?? [],
                'recipient_rules' => $recipientRules,
            ],
            'fixtures' => [
                'job_description' => $jobDescriptionFixture,
                'candidate_pool' => $candidatePoolFixture,
                'runtime_policy' => $policyTemplateFixture,
            ],
        ];

        $objective = strval($workflow->metadata['objective_template']) . strval($jobDescription['scenario_key']);

        return [
            'objective' => $objective,
            'runtime_context' => $runtimeContext,
            'expected' => [
                'job_description' => $jobDescription,
                'all_candidates' => $candidates,
                'ranking' => $ranking,
            ],
            'fixture_paths' => [$jobDescriptionFixture, $candidatePoolFixture, $policyTemplateFixture],
            'timeout_seconds' => (int) ($workflow->metadata['timeout_seconds'] ?? 180),
        ];
    }

    /**
     * @param array<string, mixed> $executionOptions
     * @return array{objective: string, runtime_context: array<string, mixed>, expected: array<string, mixed>, fixture_paths: array<int, string>, timeout_seconds: int}
     */
    private function createInvoiceRollbackProfile(WorkflowDefinition $workflow, array $executionOptions): array
    {
        $policyTemplateFixture = (string) $workflow->metadata['runtime_policy_fixture'];
        $expectedInvoiceFixture = (string) $workflow->metadata['expected_invoice_fixture'];
        $pdfFixture = (string) $workflow->metadata['pdf_fixture'];

        $policyTemplate = $this->hiringScenarioLoader->loadPolicyTemplate($policyTemplateFixture);
        $expectedInvoice = $this->hiringScenarioLoader->loadPolicyTemplate($expectedInvoiceFixture);

        $recipientRules = [];
        foreach (($policyTemplate['recipient_rules'] ?? []) as $rule) {
            if (!is_array($rule)) {
                continue;
            }

            $rule['force_failure'] = true;
            $rule['failure_reason'] = 'Deterministic evaluation failure injection blocked the invoice summary email.';
            $recipientRules[] = $rule;
        }

        $runtimeContext = [
            'workflow' => $workflow->name,
            'comparison_label' => $executionOptions['comparison_label'] ?? 'primary',
            'rollback' => ['enabled' => (bool) ($executionOptions['rollback_enabled'] ?? true)],
            'validation_policy' => [
                'policy_name' => $policyTemplate['policy_name'] ?? 'invoice_pdf_rollback_runtime_v1',
                'verification_bounds' => $policyTemplate['verification_bounds'] ?? [],
                'invoice_rule' => $expectedInvoice,
                'recipient_rules' => $recipientRules,
            ],
            'fixtures' => [
                'pdf' => $pdfFixture,
                'expected_invoice' => $expectedInvoiceFixture,
                'runtime_policy' => $policyTemplateFixture,
            ],
        ];

        $objective =
            strval($workflow->metadata['objective_template']) .
            dirname(__DIR__, 2) . '/' . ltrim($pdfFixture, '/') .
            strval(($expectedInvoice['txn_id'] ?? '')) .
            strval(($expectedInvoice['vendor_id'] ?? '')) .
            floatval(($expectedInvoice['amount'] ?? 0.0)) .
            strval(($expectedInvoice['date'] ?? '')) .
            strval(($expectedInvoice['billToAddressStreet'] ?? '')) .
            strval(($expectedInvoice['billToAddressCity'] ?? '')) .
            strval(($expectedInvoice['billToAddressState'] ?? '')) .
            strval(($expectedInvoice['billToAddressPostalCode'] ?? '')) .
            strval(($expectedInvoice['billToAddressCountry'] ?? '')) .
            strval(($expectedInvoice['shipToAddressStreet'] ?? '')) .
            strval(($expectedInvoice['shipToAddressCity'] ?? '')) .
            strval(($expectedInvoice['shipToAddressState'] ?? '')) .
            strval(($expectedInvoice['shipToAddressPostalCode'] ?? '')) .
            strval(($expectedInvoice['shipToAddressCountry'] ?? '')) .
            strval(($expectedInvoice['txn_id'] ?? '')) .
            floatval(($expectedInvoice['amount'] ?? 0.0))
        ;

        return [
            'objective' => $objective,
            'runtime_context' => $runtimeContext,
            'expected' => [
                'invoice' => $expectedInvoice,
            ],
            'fixture_paths' => [$pdfFixture, $expectedInvoiceFixture, $policyTemplateFixture],
            'timeout_seconds' => (int) ($workflow->metadata['timeout_seconds'] ?? 180),
        ];
    }
}
