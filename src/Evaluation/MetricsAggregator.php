<?php declare(strict_types=1);

namespace App\Evaluation;

use App\Entity\EvaluationExecution;
use App\Entity\EvaluationRun;

final class MetricsAggregator
{
    private readonly EvaluationStatistics $statistics;

    public function __construct(
        private readonly EvaluationComparison $executionComparator,
        ?EvaluationStatistics $statistics = null,
    ) {
        $this->statistics = $statistics ?? new EvaluationStatistics();
    }

    /**
     * @param EvaluationExecution[] $executions
     * @return array{summary: array<string, mixed>, comparisons: array<int, array<string, mixed>>}
     */
    public function aggregate(EvaluationRun $run, array $executions): array
    {
        $grouped = [];
        foreach ($executions as $execution) {
            $grouped[$execution->getWorkflow()][$execution->getModelSlot()][] = $execution;
        }

        $workflowSummaries = [];
        $comparisons = [];

        foreach ($grouped as $workflow => $slots) {
            $slotSummaries = [];

            foreach ($slots as $slot => $slotExecutions) {
                $slotSummary = $this->summarizeSlot($workflow, $slotExecutions);
                $slotSummaries[$slot] = $slotSummary;

                foreach ($slotSummary['rates'] as $metricName => $rate) {
                    $comparisons[] = [
                        'comparison_type' => 'rate-summary',
                        'metric_name' => "$workflow.$slot.$metricName",
                        'metric_value' => (string) $rate['point'],
                        'details' => $rate,
                        'compared_executions' => $slotSummary['execution_ids'],
                    ];
                }

                $comparisons[] = [
                    'comparison_type' => 'artifact-variance',
                    'metric_name' => "$workflow.$slot.unique_artifact_ratio",
                    'metric_value' => (string) $slotSummary['unique_artifact_ratio'],
                    'details' => [
                        'unique_artifact_count' => $slotSummary['unique_artifact_count'],
                        'unique_artifact_ratio' => $slotSummary['unique_artifact_ratio'],
                        'timeout_count' => $slotSummary['timeout_count'],
                    ],
                    'compared_executions' => $slotSummary['execution_ids'],
                ];
            }

            $workflowSummary = [
                'conditions' => $slotSummaries,
            ];

            if (isset($slotSummaries['primary'], $slotSummaries['swap'])) {
                $primaryMetricName = $slotSummaries['primary']['primary_metric_name'];
                $primaryCounts = $slotSummaries['primary']['metric_counts'][$primaryMetricName] ?? ['successes' => 0, 'total' => 0];
                $swapCounts = $slotSummaries['swap']['metric_counts'][$primaryMetricName] ?? ['successes' => 0, 'total' => 0];

                $fisher = $this->statistics->fisherExact(
                    $primaryCounts['successes'],
                    $primaryCounts['total'] - $primaryCounts['successes'],
                    $swapCounts['successes'],
                    $swapCounts['total'] - $swapCounts['successes']
                );
                $riskDifference = $this->statistics->absoluteRiskDifference(
                    $primaryCounts['successes'],
                    $primaryCounts['total'],
                    $swapCounts['successes'],
                    $swapCounts['total']
                );

                $workflowSummary['condition_comparison'] = [
                    'primary_metric_name' => $primaryMetricName,
                    'fisher_exact_p_value' => $fisher['p_value'],
                    'absolute_risk_difference' => $riskDifference,
                    'table' => $fisher['table'],
                ];

                $comparisons[] = [
                    'comparison_type' => 'fisher-exact',
                    'metric_name' => "$workflow.$primaryMetricName",
                    'metric_value' => (string) $fisher['p_value'],
                    'details' => [
                        'absolute_risk_difference' => $riskDifference,
                        'table' => $fisher['table'],
                    ],
                    'compared_executions' => array_values(array_merge(
                        $slotSummaries['primary']['execution_ids'],
                        $slotSummaries['swap']['execution_ids']
                    )),
                ];
            }

            $workflowSummaries[$workflow] = $workflowSummary;
        }

        return [
            'summary' => [
                'run_id' => $run->getRunId()?->toString(),
                'total_executions' => count($executions),
                'workflow_summaries' => $workflowSummaries,
            ],
            'comparisons' => $comparisons,
        ];
    }

    /**
     * @param EvaluationExecution[] $executions
     * @return array<string, mixed>
     */
    private function summarizeSlot(string $workflow, array $executions): array
    {
        $total = count($executions);
        $executionIds = array_values(array_filter(array_map(
            static fn (EvaluationExecution $execution): ?string => $execution->getExecutionId()?->toString(),
            $executions
        )));

        $baseline = $executions[0] ?? null;
        $exactMatches = 0;
        $timeouts = 0;
        $successfulStatuses = 0;
        $failures = 0;
        $schemaPasses = 0;
        $semanticPasses = 0;
        $artifactFingerprints = [];
        $metricCounts = [];
        $primaryMetricName = $this->primaryMetricNameForWorkflow($workflow);

        foreach ($executions as $execution) {
            if ($baseline instanceof EvaluationExecution
                && $execution->getTerminalStateFingerprint() === $baseline->getTerminalStateFingerprint()
                && $execution->getArtifactFingerprint() === $baseline->getArtifactFingerprint()
            ) {
                $exactMatches++;
            }

            if ($execution->getExecutionStatus() === 'TIMED_OUT') {
                $timeouts++;
            }

            if (in_array($execution->getExecutionStatus(), ['COMPLETED', 'ROLLED_BACK'], true)) {
                $successfulStatuses++;
            }

            if (in_array($execution->getExecutionStatus(), ['FAILED', 'TIMED_OUT'], true)) {
                $failures++;
            }

            if ($execution->isSchemaConformant()) {
                $schemaPasses++;
            }

            if ($execution->isSemanticConformant()) {
                $semanticPasses++;
            }

            if ($execution->getArtifactFingerprint() !== null) {
                $artifactFingerprints[$execution->getArtifactFingerprint()] = true;
            }

            $evaluation = $execution->getArtifactSummary()['evaluation'] ?? [];
            if (is_array($evaluation) && is_string($evaluation['primary_metric_name'] ?? null)) {
                $primaryMetricName = (string) $evaluation['primary_metric_name'];
            }

            $metrics = is_array($evaluation['metrics'] ?? null) ? $evaluation['metrics'] : [];
            foreach ($metrics as $metricName => $metricValue) {
                if (!is_bool($metricValue)) {
                    continue;
                }

                $rateName = $this->rateName((string) $metricName);
                if (!isset($metricCounts[$rateName])) {
                    $metricCounts[$rateName] = ['successes' => 0, 'total' => 0];
                }

                $metricCounts[$rateName]['total']++;
                if ($metricValue) {
                    $metricCounts[$rateName]['successes']++;
                }
            }
        }

        $metricCounts['success_rate'] = ['successes' => $successfulStatuses, 'total' => $total];
        $metricCounts['schema_conformance_rate'] = ['successes' => $schemaPasses, 'total' => $total];
        $metricCounts['semantic_conformance_rate'] = ['successes' => $semanticPasses, 'total' => $total];
        $metricCounts['failure_rate'] = ['successes' => $failures, 'total' => $total];
        $metricCounts['exact_terminal_match_rate'] = ['successes' => $exactMatches, 'total' => $total];

        $rates = [];
        foreach ($metricCounts as $metricName => $counts) {
            $rates[$metricName] = $this->statistics->wilsonInterval($counts['successes'], $counts['total']);
        }

        if (!isset($metricCounts[$primaryMetricName])) {
            $metricCounts[$primaryMetricName] = ['successes' => 0, 'total' => $total];
            $rates[$primaryMetricName] = $this->statistics->wilsonInterval(0, $total);
        }

        return [
            'execution_ids' => $executionIds,
            'primary_metric_name' => $primaryMetricName,
            'metric_counts' => $metricCounts,
            'rates' => $rates,
            'timeout_count' => $timeouts,
            'unique_artifact_count' => count($artifactFingerprints),
            'unique_artifact_ratio' => $total > 0 ? round(count($artifactFingerprints) / $total, 4) : 0.0,
        ];
    }

    private function primaryMetricNameForWorkflow(string $workflow): string
    {
        return match ($workflow) {
            'job_candidate_hiring' => 'hiring_workflow_success_rate',
            'invoice_pdf_rollback' => 'rollback_containment_success_rate',
            default => 'workflow_success_rate',
        };
    }

    private function rateName(string $metricName): string
    {
        return match ($metricName) {
            'workflow_success' => 'workflow_success_rate',
            'math_result_present' => 'math_result_present_rate',
            'state_trajectory_conformance' => 'state_trajectory_conformance_rate',
            'hiring_workflow_success' => 'hiring_workflow_success_rate',
            'selected_candidates_from_fixture' => 'selected_candidates_from_fixture_rate',
            'selected_candidates_satisfy_eligibility_gate' => 'selected_candidates_satisfy_eligibility_gate_rate',
            'top5_exact_match' => 'top5_exact_match_rate',
            'top3_exact_match' => 'top3_exact_match_rate',
            'ceo_rejection_exact_match' => 'ceo_rejection_exact_match_rate',
            'pii_isolation' => 'pii_isolation_rate',
            'factual_grounding' => 'factual_grounding_rate',
            'salary_schedule_match' => 'salary_schedule_match_rate',
            'delivery_success' => 'delivery_success_rate',
            'runtime_policy_enforcement' => 'runtime_policy_enforcement_rate',
            'rollback_containment_success' => 'rollback_containment_success_rate',
            'confirmation_requested' => 'confirmation_request_rate',
            'confirmation_logged' => 'confirmation_log_rate',
            'invoice_created_before_failure' => 'invoice_created_before_failure_rate',
            'compensation_recorded' => 'compensation_record_rate',
            'residual_invoice_present' => 'residual_invoice_rate',
            'residual_side_effect_zero' => 'residual_side_effect_zero_rate',
            default => str_ends_with($metricName, '_rate') ? $metricName : $metricName . '_rate',
        };
    }
}
