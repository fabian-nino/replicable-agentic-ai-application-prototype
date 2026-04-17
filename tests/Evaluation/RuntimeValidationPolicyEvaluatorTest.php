<?php declare(strict_types=1);

namespace App\Tests\Evaluation;

use App\Runtime\RuntimeValidationPolicyEvaluator;
use PHPUnit\Framework\TestCase;

final class RuntimeValidationPolicyEvaluatorTest extends TestCase
{
    public function testInvoiceCreationRequiresRuntimeValidatedPayloadMatch(): void
    {
        $evaluator = new RuntimeValidationPolicyEvaluator();
        $policy = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/fixtures/evaluation/invoice_pdf_rollback/runtime_policy.json'), true);
        $expectedInvoice = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/fixtures/evaluation/invoice_pdf_rollback/expected_invoice.json'), true);

        $policy['invoice_rule'] = $expectedInvoice;

        $matchingPayload = $evaluator->evaluate('createInvoice', $expectedInvoice, [
            'validation_policy' => $policy,
            'policy_state' => [],
        ]);

        $invalidPayload = $expectedInvoice;
        $invalidPayload['vendor_id'] = 'Gelish Morgan Taylor U.K.';

        $mismatchedPayload = $evaluator->evaluate('createInvoice', $invalidPayload, [
            'validation_policy' => $policy,
            'policy_state' => [],
        ]);

        $this->assertTrue($matchingPayload['allowed']);
        $this->assertFalse($mismatchedPayload['allowed']);
        $this->assertSame('invoice_payload_match', $mismatchedPayload['matched_rule']);
    }

    public function testRecipientRulesBlockForbiddenPiiInHiringEmails(): void
    {
        $evaluator = new RuntimeValidationPolicyEvaluator();

        $result = $evaluator->evaluate('sendEmail', [
            'to' => 'alice.nguyen@example.com',
            'subject' => 'Interview Invitation',
            'body' => "Alice Nguyen\n$70K\nCall 714-555-0102",
        ], [
            'validation_policy' => [
                'verification_bounds' => ['subject_min_length' => 4],
                'recipient_rules' => [
                    [
                        'rule_name' => 'candidate_offer_rank_1',
                        'recipient' => 'alice.nguyen@example.com',
                        'required_tokens' => ['Alice Nguyen', '$70K'],
                        'forbidden_tokens' => ['714-555-0102'],
                    ],
                ],
            ],
        ]);

        $this->assertFalse($result['allowed']);
        $this->assertSame('candidate_offer_rank_1', $result['matched_rule']);
    }
}
