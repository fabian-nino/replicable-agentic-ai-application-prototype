<?php declare(strict_types=1);

namespace App\Tests\Evaluation;

use App\Evaluation\EvaluationComparison;
use App\Evaluation\MetricsAggregator;
use App\Entity\EvaluationExecution;
use App\Entity\EvaluationRun;
use App\Evaluation\SemanticTextVectorizer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class MetricsAggregatorTest extends TestCase
{
    public function testAggregatesSummaryRates(): void
    {
        $aggregator = new MetricsAggregator(new EvaluationComparison(new SemanticTextVectorizer()));
        $run = (new EvaluationRun())->setRunId(Uuid::v4());

        $first = (new EvaluationExecution())
            ->setExecutionId(Uuid::v4())
            ->setWorkflow('math')
            ->setModelSlot('primary')
            ->setExecutionStatus('COMPLETED')
            ->setSchemaConformant(true)
            ->setSemanticConformant(true)
            ->setRollbackTriggered(false)
            ->setTerminalStateFingerprint('state-a')
            ->setArtifactFingerprint('artifact-a');

        $second = (new EvaluationExecution())
            ->setExecutionId(Uuid::v4())
            ->setWorkflow('math')
            ->setModelSlot('primary')
            ->setExecutionStatus('TIMED_OUT')
            ->setSchemaConformant(false)
            ->setSemanticConformant(false)
            ->setRollbackTriggered(false)
            ->setTerminalStateFingerprint('state-b')
            ->setArtifactFingerprint('artifact-b');

        $metrics = $aggregator->aggregate($run, [$first, $second]);

        $this->assertSame(2, $metrics['summary']['total_executions']);
        $this->assertSame(
            0.5,
            $metrics['summary']['workflow_summaries']['math']['conditions']['primary']['rates']['success_rate']['point']
        );
        $this->assertSame(
            1,
            $metrics['summary']['workflow_summaries']['math']['conditions']['primary']['timeout_count']
        );
        $this->assertNotEmpty($metrics['comparisons']);
    }
}
