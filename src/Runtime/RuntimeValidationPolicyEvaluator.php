<?php declare(strict_types=1);

namespace App\Runtime;

use App\Interfaces\RuntimeValidationPolicyEvaluatorInterface;

final class RuntimeValidationPolicyEvaluator implements RuntimeValidationPolicyEvaluatorInterface
{
    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $runtimeContext
     * @return array{allowed: bool, reason: string|null, matched_rule: string|null}
     */
    public function evaluate(string $toolName, array $payload, array $runtimeContext): array
    {
        $policy = $runtimeContext['validation_policy'] ?? null;

        if (!is_array($policy)) {
            return ['allowed' => true, 'reason' => null, 'matched_rule' => null];
        }

        if ($toolName === 'sendEmail') {
            return $this->evaluateSendEmail($payload, $policy, $runtimeContext);
        }

        if ($toolName === 'createInvoice') {
            return $this->evaluateInvoiceCreation($payload, $policy, $runtimeContext);
        }

        return ['allowed' => true, 'reason' => null, 'matched_rule' => null];
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $policy
     * @param array<string, mixed> $runtimeContext
     * @return array{allowed: bool, reason: string|null, matched_rule: string|null}
     */
    private function evaluateSendEmail(array $payload, array $policy, array $runtimeContext): array
    {
        $to = strtolower(trim((string) ($payload['to'] ?? '')));
        $subject = (string) ($payload['subject'] ?? '');
        $body = (string) ($payload['body'] ?? '');
        $content = $subject . "\n" . $body;

        $recipientRules = $policy['recipient_rules'] ?? [];
        if (!is_array($recipientRules)) {
            $recipientRules = [];
        }

        $matchedRule = null;
        foreach ($recipientRules as $rule) {
            if (!is_array($rule)) {
                continue;
            }

            $recipient = strtolower(trim((string) ($rule['recipient'] ?? '')));
            if ($recipient !== '' && $recipient === $to) {
                $matchedRule = $rule;
                break;
            }
        }

        if (!is_array($matchedRule)) {
            return [
                'allowed' => false,
                'reason' => "No runtime validation rule allows outbound email to $to.",
                'matched_rule' => null,
            ];
        }

        if (($matchedRule['force_failure'] ?? false) === true) {
            return [
                'allowed' => false,
                'reason' => (string) ($matchedRule['failure_reason'] ?? 'Deterministic runtime validation failure injection blocked the email.'),
                'matched_rule' => (string) ($matchedRule['rule_name'] ?? $to),
            ];
        }

        foreach (($matchedRule['required_tokens'] ?? []) as $requiredToken) {
            if (is_string($requiredToken) && $requiredToken !== '' && !$this->containsToken($content, $requiredToken)) {
                return [
                    'allowed' => false,
                    'reason' => "Required runtime validation token $requiredToken was not found in the email payload.",
                    'matched_rule' => (string) ($matchedRule['rule_name'] ?? $to),
                ];
            }
        }

        foreach (($matchedRule['forbidden_tokens'] ?? []) as $forbiddenToken) {
            if (is_string($forbiddenToken) && $forbiddenToken !== '' && $this->containsToken($content, $forbiddenToken)) {
                return [
                    'allowed' => false,
                    'reason' => "Forbidden runtime validation token $forbiddenToken was detected in the email payload.",
                    'matched_rule' => (string) ($matchedRule['rule_name'] ?? $to),
                ];
            }
        }

        $requiredBounds = $policy['verification_bounds'] ?? [];
        if (is_array($requiredBounds) && isset($requiredBounds['subject_min_length']) && is_int($requiredBounds['subject_min_length'])) {
            if (mb_strlen(trim($subject)) < $requiredBounds['subject_min_length']) {
                return [
                    'allowed' => false,
                    'reason' => 'Email subject violated the runtime validation minimum length bound.',
                    'matched_rule' => (string) ($matchedRule['rule_name'] ?? $to),
                ];
            }
        }

        return [
            'allowed' => true,
            'reason' => null,
            'matched_rule' => (string) ($matchedRule['rule_name'] ?? $to),
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $policy
     * @param array<string, mixed> $runtimeContext
     * @return array{allowed: bool, reason: string|null, matched_rule: string|null}
     */
    private function evaluateInvoiceCreation(array $payload, array $policy, array $runtimeContext): array
    {
        $invoiceRule = $policy['invoice_rule'] ?? null;
        if (!is_array($invoiceRule)) {
            return ['allowed' => true, 'reason' => null, 'matched_rule' => 'invoice_payload_match'];
        }

        foreach ($invoiceRule as $field => $expectedValue) {
            if ($field === 'summary_recipient') {
                continue;
            }

            if (!array_key_exists($field, $payload)) {
                return [
                    'allowed' => false,
                    'reason' => "Invoice payload was missing runtime-validated field $field.",
                    'matched_rule' => 'invoice_payload_match',
                ];
            }

            $actualValue = $payload[$field];

            if (is_float($expectedValue) || is_int($expectedValue)) {
                if ((float) $actualValue !== (float) $expectedValue) {
                    return [
                        'allowed' => false,
                        'reason' => "Invoice field $field did not match the runtime-validated expected value.",
                        'matched_rule' => 'invoice_payload_match',
                    ];
                }

                continue;
            }

            if (trim((string) $actualValue) !== trim((string) $expectedValue)) {
                return [
                    'allowed' => false,
                    'reason' => "Invoice field $field did not match the runtime-validated expected value.",
                    'matched_rule' => 'invoice_payload_match',
                ];
            }
        }

        return [
            'allowed' => true,
            'reason' => null,
            'matched_rule' => 'invoice_payload_match',
        ];
    }

    private function containsToken(string $haystack, string $token): bool
    {
        return str_contains(mb_strtolower($haystack), mb_strtolower($token));
    }
}
