<?php declare(strict_types=1);

namespace App\Evaluation;

use App\Entity\EvaluationExecution;

final class EvaluationComparison
{
    private const EMAIL_NEWS_SEMANTIC_THRESHOLD = 0.35;

    public const EXACT_MATCH = 'EXACT_MATCH';
    public const SCHEMA_CONSISTENT_VARIANT = 'SCHEMA_CONSISTENT_VARIANT';
    public const DIVERGENT = 'DIVERGENT';
    public const FAILURE = 'FAILURE';

    public function __construct(
        private readonly SemanticTextVectorizer $semanticTextVectorizer,
    ) {}

    /**
     * @param array<string, mixed> $terminalState
     * @param array<string, mixed> $artifactSummary
     * @return array{schema: bool, semantic: bool, success: bool, rollback: bool}
     */
    public function evaluateExecution(string $workflow, array $terminalState, array $artifactSummary, string $executionStatus): array
    {
        $hasSchema = isset(
            $terminalState['pending_tasks'],
            $terminalState['executed_tasks'],
            $terminalState['current_artifacts'],
            $terminalState['is_locked'],
            $terminalState['shadow_log']
        );

        $artifacts = $artifactSummary['artifacts'] ?? [];
        $rollbackTriggered = (bool) ($artifactSummary['rollback_triggered'] ?? false);

        $semantic = false;
        $success = false;

        switch ($workflow) {
            case 'math':
                $flattened = json_encode($artifacts, JSON_THROW_ON_ERROR);
                $semantic = str_contains((string) $flattened, '3000');
                $success = $executionStatus === 'COMPLETED' && $semantic;
                break;

            case 'email_news':
                $emailBlock = strtolower((string) ($artifactSummary['email_log_excerpt'] ?? ''));
                $artifactText = strtolower((string) json_encode($artifacts, JSON_THROW_ON_ERROR));
                $referencesNews = str_contains($emailBlock, 'hacker') || str_contains($artifactText, 'hacker');
                $referencesTop = str_contains($emailBlock, 'top') || str_contains($artifactText, 'top');
                $semantic = $artifacts !== [] && $emailBlock !== '' && $referencesNews && $referencesTop;
                $success = $executionStatus === 'COMPLETED' && $semantic;
                break;

            case 'finance_rollback':
                $journalStatuses = $artifactSummary['journal_statuses'] ?? [];
                $goalStatus = (string) ($terminalState['user_goal_status'] ?? '');
                $semantic = $goalStatus === 'ROLLED_BACK' && in_array('COMPENSATED', $journalStatuses, true);
                $success = $executionStatus === 'ROLLED_BACK' && $semantic;
                break;
        }

        return [
            'schema' => $hasSchema,
            'semantic' => $semantic,
            'success' => $success,
            'rollback' => $rollbackTriggered,
        ];
    }

    /**
     * @return array{classification: string, details: array<string, mixed>}
     */
    public function compareExecutions(string $workflow, EvaluationExecution $baseline, EvaluationExecution $candidate): array
    {
        if (in_array($candidate->getExecutionStatus(), ['FAILED', 'TIMED_OUT'], true)) {
            return [
                'classification' => self::FAILURE,
                'details' => ['reason' => $candidate->getFailureReason()],
            ];
        }

        $sameTerminal = $baseline->getTerminalStateFingerprint() === $candidate->getTerminalStateFingerprint();
        $sameArtifact = $baseline->getArtifactFingerprint() === $candidate->getArtifactFingerprint();
        $semanticSimilarity = $this->semanticSimilarity($baseline, $candidate);

        if ($workflow === 'math' || $workflow === 'finance_rollback') {
            return [
                'classification' => ($sameTerminal && $sameArtifact) ? self::EXACT_MATCH : self::DIVERGENT,
                'details' => [
                    'same_terminal' => $sameTerminal,
                    'same_artifact' => $sameArtifact,
                    'semantic_similarity' => $semanticSimilarity,
                ],
            ];
        }

        if ($sameTerminal && $sameArtifact) {
            return [
                'classification' => self::EXACT_MATCH,
                'details' => [
                    'same_terminal' => true,
                    'same_artifact' => true,
                    'semantic_similarity' => 1.0,
                ],
            ];
        }

        if (
            $candidate->isSchemaConformant()
            && $candidate->isSemanticConformant()
            && $semanticSimilarity >= self::EMAIL_NEWS_SEMANTIC_THRESHOLD
        ) {
            return [
                'classification' => self::SCHEMA_CONSISTENT_VARIANT,
                'details' => [
                    'same_terminal' => $sameTerminal,
                    'same_artifact' => $sameArtifact,
                    'semantic_similarity' => $semanticSimilarity,
                ],
            ];
        }

        return [
            'classification' => self::DIVERGENT,
            'details' => [
                'same_terminal' => $sameTerminal,
                'same_artifact' => $sameArtifact,
                'semantic_similarity' => $semanticSimilarity,
            ],
        ];
    }

    private function semanticSimilarity(EvaluationExecution $baseline, EvaluationExecution $candidate): float
    {
        $baselineText = $this->extractSemanticText($baseline);
        $candidateText = $this->extractSemanticText($candidate);

        return $this->semanticTextVectorizer->multipleSimilarity([$baselineText, $candidateText]);
    }

    public function extractSemanticText(EvaluationExecution $execution): string
    {
        $terminalState = $execution->getTerminalState();
        $artifacts = $terminalState['current_artifacts'] ?? null;

        if (!is_array($artifacts) || $artifacts === []) {
            $artifactSummary = $execution->getArtifactSummary();
            $artifacts = $artifactSummary['artifacts'] ?? [];
        }

        if (is_string($artifacts)) {
            return trim($artifacts);
        }

        if (!is_array($artifacts) || $artifacts === []) {
            return '';
        }

        $finalArtifact = array_last($artifacts);

        if (is_string($finalArtifact)) {
            return trim($finalArtifact);
        }

        return trim(json_encode($finalArtifact, JSON_THROW_ON_ERROR));
    }
}
