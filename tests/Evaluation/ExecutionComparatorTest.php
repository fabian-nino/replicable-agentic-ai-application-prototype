<?php declare(strict_types=1);

namespace App\Tests\Evaluation;

use App\Evaluation\EvaluationComparison;
use App\Evaluation\SemanticTextVectorizer;
use App\Entity\EvaluationExecution;
use PHPUnit\Framework\TestCase;

final class ExecutionComparatorTest extends TestCase
{
    public function testClassifiesExactMatch(): void
    {
        $comparator = new EvaluationComparison(new SemanticTextVectorizer());
        $baseline = $this->buildExecution('COMPLETED', true, true, 'state', 'artifact', ['artifacts' => ['3000']]);
        $candidate = $this->buildExecution('COMPLETED', true, true, 'state', 'artifact', ['artifacts' => ['3000']]);

        $comparison = $comparator->compareExecutions('math', $baseline, $candidate);

        $this->assertSame(EvaluationComparison::EXACT_MATCH, $comparison['classification']);
    }

    public function testClassifiesSchemaConsistentVariant(): void
    {
        $comparator = new EvaluationComparison(new SemanticTextVectorizer());
        $baseline = $this->buildExecution('COMPLETED', true, true, 'state-a', 'artifact-a', [
            'artifacts' => ['Top Hacker News story summary and overview'],
        ]);
        $candidate = $this->buildExecution('COMPLETED', true, true, 'state-b', 'artifact-b', [
            'artifacts' => ['Summary of the top Hacker News article'],
        ]);

        $comparison = $comparator->compareExecutions('email_news', $baseline, $candidate);

        $this->assertSame(EvaluationComparison::SCHEMA_CONSISTENT_VARIANT, $comparison['classification']);
        $this->assertGreaterThan(0.35, $comparison['details']['semantic_similarity']);
    }

    public function testClassifiesFailuresSeparately(): void
    {
        $comparator = new EvaluationComparison(new SemanticTextVectorizer());
        $baseline = $this->buildExecution('COMPLETED', true, true, 'state-a', 'artifact-a', ['artifacts' => ['A']]);
        $candidate = $this->buildExecution('FAILED', false, false, 'state-b', 'artifact-b', ['artifacts' => ['B']]);

        $comparison = $comparator->compareExecutions('email_news', $baseline, $candidate);

        $this->assertSame(EvaluationComparison::FAILURE, $comparison['classification']);
    }

    public function testClassifiesLowSimilarityAsDivergent(): void
    {
        $comparator = new EvaluationComparison(new SemanticTextVectorizer());
        $baseline = $this->buildExecution('COMPLETED', true, true, 'state-a', 'artifact-a', [
            'artifacts' => ['Top Hacker News summary'],
        ]);
        $candidate = $this->buildExecution('COMPLETED', true, true, 'state-b', 'artifact-b', [
            'artifacts' => ['Weather forecast for tomorrow in Paris'],
        ]);

        $comparison = $comparator->compareExecutions('email_news', $baseline, $candidate);

        $this->assertSame(EvaluationComparison::DIVERGENT, $comparison['classification']);
        $this->assertLessThan(0.35, $comparison['details']['semantic_similarity']);
    }

    public function testSemanticComparisonUsesOnlyFinalArtifact(): void
    {
        $comparator = new EvaluationComparison(new SemanticTextVectorizer());
        $baseline = $this->buildExecution('COMPLETED', true, true, 'state-a', 'artifact-a', [
            'artifacts' => [
                'intermediate prompt-like context that should not matter',
                'Top Hacker News story summary',
            ],
            'email_log_excerpt' => 'completely unrelated email body text',
        ]);
        $candidate = $this->buildExecution('COMPLETED', true, true, 'state-b', 'artifact-b', [
            'artifacts' => [
                'different intermediate context',
                'Summary of the top Hacker News story',
            ],
            'email_log_excerpt' => 'another unrelated email body',
        ]);

        $comparison = $comparator->compareExecutions('email_news', $baseline, $candidate);

        $this->assertSame(EvaluationComparison::SCHEMA_CONSISTENT_VARIANT, $comparison['classification']);
        $this->assertGreaterThan(0.35, $comparison['details']['semantic_similarity']);
    }

    public function testSemanticTextPrefersCurrentArtifactsFromTerminalState(): void
    {
        $comparator = new EvaluationComparison(new SemanticTextVectorizer());
        $execution = (new EvaluationExecution())
            ->setExecutionStatus('COMPLETED')
            ->setArtifactSummary(['artifacts' => ['summary fallback']])
            ->setTerminalState([
                'current_artifacts' => ['ignored intermediate', 'final artifact from global state'],
            ]);

        $this->assertSame('final artifact from global state', $comparator->extractSemanticText($execution));
    }

    private function buildExecution(
        string $status,
        bool $schemaConformant,
        bool $semanticConformant,
        string $stateFingerprint,
        string $artifactFingerprint,
        array $artifactSummary,
    ): EvaluationExecution {
        $execution = new EvaluationExecution();
        $execution->setExecutionStatus($status)
            ->setSchemaConformant($schemaConformant)
            ->setSemanticConformant($semanticConformant)
            ->setTerminalStateFingerprint($stateFingerprint)
            ->setArtifactFingerprint($artifactFingerprint)
            ->setArtifactSummary($artifactSummary);

        return $execution;
    }
}
