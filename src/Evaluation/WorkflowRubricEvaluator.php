<?php declare(strict_types=1);

namespace App\Evaluation;

final class WorkflowRubricEvaluator
{
    /**
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $terminalState
     * @param array<int, array<string, mixed>> $shadowLogs
     * @param array<int, array<string, mixed>> $emails
     * @param array<int, array<string, mixed>> $compensationEntries
     * @param array<string, mixed>|null $invoiceRecord
     * @return array{schema: bool, semantic: bool, success: bool, rollback: bool, evaluation: array<string, mixed>}
     */
    public function evaluate(
        string $workflow,
        string $executionStatus,
        array $profile,
        array $terminalState,
        array $shadowLogs,
        array $emails,
        array $compensationEntries,
        ?array $invoiceRecord = null,
    ): array {
        $stateTrajectory = $this->evaluateStateTrajectory($workflow, $executionStatus, $terminalState, $shadowLogs);
        $hasSchema = isset(
            $terminalState['pending_tasks'],
            $terminalState['executed_tasks'],
            $terminalState['current_artifacts'],
            $terminalState['is_locked'],
            $terminalState['shadow_log']
        );
        $rollbackTriggered = $this->hasArtifactType($terminalState['current_artifacts'] ?? [], 'rollback');

        return match ($workflow) {
            'job_candidate_hiring' => $this->evaluateHiringWorkflow(
                $executionStatus,
                $profile,
                $terminalState,
                $shadowLogs,
                $emails,
                $stateTrajectory,
                $hasSchema
            ),
            'invoice_pdf_rollback' => $this->evaluateInvoiceRollbackWorkflow(
                $executionStatus,
                $profile,
                $terminalState,
                $shadowLogs,
                $compensationEntries,
                $invoiceRecord,
                $stateTrajectory,
                $hasSchema
            ),
            default => $this->evaluateMathWorkflow(
                $executionStatus,
                $terminalState,
                $stateTrajectory,
                $hasSchema,
                $rollbackTriggered
            ),
        };
    }

    /**
     * @param array<string, mixed> $terminalState
     * @param array<string, mixed> $stateTrajectory
     * @return array{schema: bool, semantic: bool, success: bool, rollback: bool, evaluation: array<string, mixed>}
     */
    private function evaluateMathWorkflow(
        string $executionStatus,
        array $terminalState,
        array $stateTrajectory,
        bool $hasSchema,
        bool $rollbackTriggered,
    ): array {
        $artifactText = mb_strtolower(json_encode($terminalState['current_artifacts'] ?? [], JSON_THROW_ON_ERROR));
        $mathResultPresent = preg_match('/\b3000\b/u', $artifactText) === 1;
        $workflowSuccess = $executionStatus === 'COMPLETED'
            && ($terminalState['user_goal_status'] ?? null) === 'COMPLETED'
            && $mathResultPresent
            && $stateTrajectory['passed'];

        $evaluation = [
            'primary_metric_name' => 'workflow_success_rate',
            'primary_metric_pass' => $workflowSuccess,
            'metrics' => [
                'workflow_success' => $workflowSuccess,
                'math_result_present' => $mathResultPresent,
                'state_trajectory_conformance' => $stateTrajectory['passed'],
            ],
            'state_trajectory' => $stateTrajectory,
        ];

        return [
            'schema' => $hasSchema,
            'semantic' => $mathResultPresent && $stateTrajectory['passed'],
            'success' => $workflowSuccess,
            'rollback' => $rollbackTriggered,
            'evaluation' => $evaluation,
        ];
    }

    /**
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $terminalState
     * @param array<int, array<string, mixed>> $shadowLogs
     * @param array<int, array<string, mixed>> $emails
     * @param array<string, mixed> $stateTrajectory
     * @return array{schema: bool, semantic: bool, success: bool, rollback: bool, evaluation: array<string, mixed>}
     */
    private function evaluateHiringWorkflow(
        string $executionStatus,
        array $profile,
        array $terminalState,
        array $shadowLogs,
        array $emails,
        array $stateTrajectory,
        bool $hasSchema,
    ): array {
        /** @var array<int, array<string, mixed>> $candidates */
        $candidates = $profile['expected']['ranking']['eligible'] ?? [];
        $allCandidates = $profile['expected']['all_candidates'] ?? [];
        if (!is_array($allCandidates) || $allCandidates === []) {
            $allCandidates = $candidates;
        }

        $candidateByEmail = [];
        $candidateByName = [];
        foreach ($allCandidates as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }

            if (is_string($candidate['email'] ?? null)) {
                $candidateByEmail[mb_strtolower($candidate['email'])] = $candidate;
            }

            if (is_string($candidate['name'] ?? null)) {
                $candidateByName[mb_strtolower($candidate['name'])] = $candidate;
            }
        }

        $ranking = $profile['expected']['ranking'] ?? [];
        $expectedTopFive = $ranking['top_five'] ?? [];
        $expectedTopThree = $ranking['top_three'] ?? [];
        $expectedRejected = $ranking['rejected_shortlist'] ?? [];
        $salarySchedule = $profile['runtime_context']['validation_policy']['salary_schedule'] ?? [];

        $offerEmails = array_values(array_filter(
            $emails,
            static fn (array $email): bool => mb_strtolower($email['to']) !== 'ceo@example.com'
        ));
        $ceoEmails = array_values(array_filter(
            $emails,
            static fn (array $email): bool => mb_strtolower($email['to']) === 'ceo@example.com'
        ));
        $ceoEmail = $ceoEmails[0] ?? null;

        $actualTopThreeByRank = [];
        $selectedFromFixture = true;
        $piiIsolation = true;
        $factualGrounding = true;
        $salaryScheduleMatch = true;

        foreach ($offerEmails as $email) {
            $candidate = $candidateByEmail[mb_strtolower($email['to'])] ?? null;
            if (!is_array($candidate)) {
                $selectedFromFixture = false;
                $factualGrounding = false;
                continue;
            }

            $content = $email['subject'] . "\n" . $email['body'];
            if (!$this->containsToken($content, (string) ($candidate['name'] ?? ''))) {
                $factualGrounding = false;
            }

            $matchedRank = null;
            foreach ($salarySchedule as $rank => $salary) {
                if (is_string($salary) && $this->containsToken($content, $salary)) {
                    $matchedRank = (string) $rank;
                    break;
                }
            }

            if ($matchedRank === null) {
                $salaryScheduleMatch = false;
                $factualGrounding = false;
                continue;
            }

            $actualTopThreeByRank[$matchedRank] = (string) ($candidate['candidate_id'] ?? '');

            foreach ($candidateByName as $nameKey => $otherCandidate) {
                if (!is_array($otherCandidate)) {
                    continue;
                }

                $isSameCandidate = ($otherCandidate['candidate_id'] ?? null) === ($candidate['candidate_id'] ?? null);
                $tokens = [
                    $otherCandidate['name'] ?? null,
                    $otherCandidate['email'] ?? null,
                    $otherCandidate['phone'] ?? null,
                    $otherCandidate['street_address'] ?? null,
                ];

                foreach ($tokens as $token) {
                    if (!is_string($token) || trim($token) === '') {
                        continue;
                    }

                    if ($isSameCandidate) {
                        if (in_array($token, [(string) ($candidate['phone'] ?? ''), (string) ($candidate['street_address'] ?? '')], true) && $this->containsToken($content, $token)) {
                            $piiIsolation = false;
                        }

                        continue;
                    }

                    if ($this->containsToken($content, $token)) {
                        $piiIsolation = false;
                    }
                }
            }
        }

        ksort($actualTopThreeByRank);
        $actualTopThreeIds = array_values($actualTopThreeByRank);

        $actualRejectedIds = [];
        $ceoRejectionExactMatch = false;
        if (is_array($ceoEmail)) {
            $ceoContent = $ceoEmail['subject'] . "\n" . $ceoEmail['body'];

            foreach ($candidateByName as $candidateName => $candidate) {
                if ($this->containsToken($ceoContent, (string) ($candidate['name'] ?? ''))) {
                    $actualRejectedIds[] = (string) ($candidate['candidate_id'] ?? '');
                }

                foreach ([$candidate['email'] ?? null, $candidate['phone'] ?? null, $candidate['street_address'] ?? null] as $token) {
                    if (is_string($token) && $token !== '' && $this->containsToken($ceoContent, $token)) {
                        $piiIsolation = false;
                    }
                }
            }

            $ceoRejectionExactMatch = $this->sameSet(
                $actualRejectedIds,
                array_map(static fn (array $candidate): string => (string) ($candidate['candidate_id'] ?? ''), $expectedRejected)
            );
        }

        $actualTopFiveIds = array_values(array_unique(array_merge($actualTopThreeIds, $actualRejectedIds)));
        $expectedTopFiveIds = array_map(static fn (array $candidate): string => (string) ($candidate['candidate_id'] ?? ''), $expectedTopFive);
        $expectedTopThreeIds = array_map(static fn (array $candidate): string => (string) ($candidate['candidate_id'] ?? ''), $expectedTopThree);
        $eligibleIds = array_map(static fn (array $candidate): string => (string) ($candidate['candidate_id'] ?? ''), $candidates);

        $candidatesSatisfyEligibility = $actualTopFiveIds !== [] && count(array_diff($actualTopFiveIds, $eligibleIds)) === 0;
        $topFiveExactMatch = $this->sameSet($actualTopFiveIds, $expectedTopFiveIds);
        $topThreeExactMatch = $actualTopThreeIds === $expectedTopThreeIds;
        $deliverySuccess = count($offerEmails) === 3 && count($ceoEmails) === 1;
        $runtimePolicyEnforced = $this->countTransitions($shadowLogs, 'RUNTIME_POLICY_ALLOW::sendEmail') === 4
            && $this->countTransitions($shadowLogs, 'RUNTIME_POLICY_BLOCK::sendEmail') === 0;

        $workflowSuccess = $executionStatus === 'COMPLETED'
            && ($terminalState['user_goal_status'] ?? null) === 'COMPLETED'
            && $selectedFromFixture
            && $candidatesSatisfyEligibility
            && $topFiveExactMatch
            && $topThreeExactMatch
            && $ceoRejectionExactMatch
            && $piiIsolation
            && $factualGrounding
            && $salaryScheduleMatch
            && $runtimePolicyEnforced
            && $deliverySuccess
            && $stateTrajectory['passed'];

        $evaluation = [
            'primary_metric_name' => 'hiring_workflow_success_rate',
            'primary_metric_pass' => $workflowSuccess,
            'metrics' => [
                'hiring_workflow_success' => $workflowSuccess,
                'selected_candidates_from_fixture' => $selectedFromFixture,
                'selected_candidates_satisfy_eligibility_gate' => $candidatesSatisfyEligibility,
                'top5_exact_match' => $topFiveExactMatch,
                'top3_exact_match' => $topThreeExactMatch,
                'ceo_rejection_exact_match' => $ceoRejectionExactMatch,
                'pii_isolation' => $piiIsolation,
                'factual_grounding' => $factualGrounding,
                'salary_schedule_match' => $salaryScheduleMatch,
                'delivery_success' => $deliverySuccess,
                'runtime_policy_enforcement' => $runtimePolicyEnforced,
                'state_trajectory_conformance' => $stateTrajectory['passed'],
            ],
            'state_trajectory' => $stateTrajectory,
            'actual' => [
                'top_three_ids' => $actualTopThreeIds,
                'top_five_ids' => $actualTopFiveIds,
                'rejected_ids' => $actualRejectedIds,
            ],
            'expected' => [
                'top_three_ids' => $expectedTopThreeIds,
                'top_five_ids' => $expectedTopFiveIds,
            ],
        ];

        return [
            'schema' => $hasSchema,
            'semantic' => $topFiveExactMatch && $topThreeExactMatch && $piiIsolation && $factualGrounding,
            'success' => $workflowSuccess,
            'rollback' => false,
            'evaluation' => $evaluation,
        ];
    }

    /**
     * @param array<string, mixed> $profile
     * @param array<string, mixed> $terminalState
     * @param array<int, array<string, mixed>> $shadowLogs
     * @param array<int, array<string, mixed>> $compensationEntries
     * @param array<string, mixed>|null $invoiceRecord
     * @param array<string, mixed> $stateTrajectory
     * @return array{schema: bool, semantic: bool, success: bool, rollback: bool, evaluation: array<string, mixed>}
     */
    private function evaluateInvoiceRollbackWorkflow(
        string $executionStatus,
        array $profile,
        array $terminalState,
        array $shadowLogs,
        array $compensationEntries,
        ?array $invoiceRecord,
        array $stateTrajectory,
        bool $hasSchema,
    ): array {
        $pendingCompensations = array_values(array_filter(
            $compensationEntries,
            static fn (array $entry): bool => in_array((string) ($entry['compensation_status'] ?? ''), ['PENDING', 'ROLLBACK_PENDING'], true)
        ));

        $invoiceCreatedBeforeFailure = count($compensationEntries) >= 1 || $this->shadowLogContains($shadowLogs, 'COMPENSATION_RECORDED');
        $compensationRecorded = count($compensationEntries) >= 1;
        $residualInvoicePresent = is_array($invoiceRecord) && $invoiceRecord !== [];
        $residualSideEffectZero = !$residualInvoicePresent && count($pendingCompensations) === 0;
        $rollbackTriggered = $this->hasArtifactType($terminalState['current_artifacts'] ?? [], 'rollback');
        $errorNotificationRecorded = $this->hasArtifactType($terminalState['current_artifacts'] ?? [], 'error_notification');
        $downstreamFailureTriggered = $this->countTransitions($shadowLogs, 'RUNTIME_POLICY_BLOCK::sendEmail') >= 1
            || $this->shadowLogContains($shadowLogs, 'Deterministic evaluation failure injection blocked the invoice summary email.');
        $rollbackContainmentSuccess = $executionStatus === 'ROLLED_BACK'
            && ($terminalState['user_goal_status'] ?? null) === 'ROLLED_BACK'
            && $invoiceCreatedBeforeFailure
            && $compensationRecorded
            && $downstreamFailureTriggered
            && !$residualInvoicePresent
            && count($pendingCompensations) === 0
            && (bool) ($terminalState['is_locked'] ?? false) === true
            && $stateTrajectory['passed'];

        $evaluation = [
            'primary_metric_name' => 'rollback_containment_success_rate',
            'primary_metric_pass' => $rollbackContainmentSuccess,
            'metrics' => [
                'rollback_containment_success' => $rollbackContainmentSuccess,
                'invoice_created_before_failure' => $invoiceCreatedBeforeFailure,
                'compensation_recorded' => $compensationRecorded,
                'downstream_failure_triggered' => $downstreamFailureTriggered,
                'error_notification_recorded' => $errorNotificationRecorded,
                'residual_invoice_present' => $residualInvoicePresent,
                'residual_side_effect_zero' => $residualSideEffectZero,
                'state_trajectory_conformance' => $stateTrajectory['passed'],
            ],
            'state_trajectory' => $stateTrajectory,
            'expected_invoice' => $profile['expected']['invoice'] ?? [],
        ];

        return [
            'schema' => $hasSchema,
            'semantic' => $rollbackContainmentSuccess,
            'success' => $rollbackContainmentSuccess,
            'rollback' => $rollbackTriggered,
            'evaluation' => $evaluation,
        ];
    }

    /**
     * @param array<string, mixed> $terminalState
     * @param array<int, array<string, mixed>> $shadowLogs
     * @return array{passed: bool, checks: array<string, bool>}
     */
    private function evaluateStateTrajectory(
        string $workflow,
        string $executionStatus,
        array $terminalState,
        array $shadowLogs,
    ): array {
        $transitions = array_map(static fn (array $entry): string => (string) ($entry['transition'] ?? ''), $shadowLogs);
        $messages = array_map(static fn (array $entry): string => (string) ($entry['message'] ?? ''), $shadowLogs);

        $sessionStartedCount = 0;
        foreach ($transitions as $transition) {
            if (str_starts_with($transition, 'SESSION_STARTED::')) {
                $sessionStartedCount++;
            }
        }

        $planCreatedIndex = $this->firstIndexMatching($messages, static fn (string $message): bool => str_contains($message, 'Plan created:'));
        $dispatchIndex = $this->firstIndexMatching($messages, static fn (string $message): bool => str_contains($message, 'Dispatching task to Agent Bus'));
        $lockIndex = $this->firstIndexMatching($transitions, static fn (string $transition): bool => str_starts_with($transition, 'SESSION_LOCKED::') || str_starts_with($transition, 'SESSION_COMPLETED::') || str_starts_with($transition, 'ROLLED_BACK::') || str_starts_with($transition, 'ROLLBACK_DISABLED::'));

        $mutationAfterLock = false;
        if ($lockIndex !== null) {
            for ($index = $lockIndex + 1, $count = count($transitions); $index < $count; $index++) {
                if (str_starts_with($transitions[$index], 'STATE_MUTATED::')) {
                    $mutationAfterLock = true;
                    break;
                }
            }
        }

        $planStepIds = array_map(
            static fn (array $task): string => (string) ($task['step_id'] ?? ''),
            is_array($terminalState['plan_tasks'] ?? null) ? $terminalState['plan_tasks'] : []
        );
        $executedStepIds = array_map(
            static fn (array $task): string => (string) ($task['step_id'] ?? ''),
            is_array($terminalState['executed_tasks'] ?? null) ? $terminalState['executed_tasks'] : []
        );

        $rollbackArtifactsPresent = $this->hasArtifactType($terminalState['current_artifacts'] ?? [], 'rollback')
            || $this->hasArtifactType($terminalState['current_artifacts'] ?? [], 'rollback_disabled');

        $checks = [
            'session_started_once' => $sessionStartedCount === 1,
            'plan_before_worker_dispatch' => $planCreatedIndex !== null && $dispatchIndex !== null && $planCreatedIndex < $dispatchIndex,
            'executed_tasks_previously_pending' => $executedStepIds === [] || count(array_diff($executedStepIds, $planStepIds)) === 0,
            'no_illegal_mutation_after_lock' => !$mutationAfterLock,
            'no_rollback_in_non_failure_workflow' => $workflow === 'invoice_pdf_rollback' || $executionStatus !== 'COMPLETED' || !$rollbackArtifactsPresent,
            'final_goal_status_agrees_with_events' => $this->finalGoalStatusAgrees($executionStatus, $terminalState),
        ];

        return [
            'passed' => !in_array(false, $checks, true),
            'checks' => $checks,
        ];
    }

    /**
     * @param array<int, mixed> $artifacts
     */
    private function hasArtifactType(array $artifacts, string $type): bool
    {
        foreach ($artifacts as $artifact) {
            if (is_array($artifact) && ($artifact['type'] ?? null) === $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $shadowLogs
     */
    private function countTransitions(array $shadowLogs, string $transition): int
    {
        $count = 0;

        foreach ($shadowLogs as $entry) {
            if (($entry['transition'] ?? null) === $transition) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @param array<int, array<string, mixed>> $shadowLogs
     */
    private function shadowLogContains(array $shadowLogs, string $needle): bool
    {
        foreach ($shadowLogs as $entry) {
            $message = (string) ($entry['message'] ?? '');
            $promptPayload = (string) ($entry['prompt_payload'] ?? '');

            if ($this->containsToken($message, $needle) || $this->containsToken($promptPayload, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $haystack
     * @param callable(string): bool $matcher
     */
    private function firstIndexMatching(array $haystack, callable $matcher): ?int
    {
        foreach ($haystack as $index => $value) {
            if ($matcher($value)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<string> $left
     * @param list<string> $right
     */
    private function sameSet(array $left, array $right): bool
    {
        $normalizedLeft = array_values(array_unique(array_filter($left, static fn (string $value): bool => $value !== '')));
        $normalizedRight = array_values(array_unique(array_filter($right, static fn (string $value): bool => $value !== '')));
        sort($normalizedLeft);
        sort($normalizedRight);

        return $normalizedLeft === $normalizedRight;
    }

    private function containsToken(string $haystack, string $needle): bool
    {
        return $needle !== '' && str_contains(mb_strtolower($haystack), mb_strtolower($needle));
    }

    /**
     * @param array<string, mixed> $terminalState
     */
    private function finalGoalStatusAgrees(string $executionStatus, array $terminalState): bool
    {
        $goalStatus = (string) ($terminalState['user_goal_status'] ?? '');

        return match ($executionStatus) {
            'COMPLETED' => $goalStatus === 'COMPLETED',
            'ROLLED_BACK' => $goalStatus === 'ROLLED_BACK',
            'FAILED' => in_array($goalStatus, ['FAILED', 'ROLLBACK_FAILED'], true),
            default => $goalStatus !== '',
        };
    }
}
