<?php declare(strict_types=1);

namespace App\Tests\Evaluation;

use App\Entity\EvaluationExecution;
use App\Entity\EvaluationRun;
use App\Evaluation\ReviewPackageExporter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class ReviewPackageExporterTest extends TestCase
{
    public function testExportNormalizesBinaryValuesIntoJsonSafeOutput(): void
    {
        $baseDirectory = sys_get_temp_dir() . '/review-package-' . uniqid('', true);
        $exporter = new ReviewPackageExporter($baseDirectory);

        $run = (new EvaluationRun())->setRunId(Uuid::v4());
        $execution = (new EvaluationExecution())
            ->setExecutionId(Uuid::v4())
            ->setOrdinalPosition(1)
            ->setWorkflow('math')
            ->setModelSlot('primary')
            ->setExecutionStatus('COMPLETED');

        $binaryEntryId = Uuid::v4()->toBinary();

        $path = $exporter->export(
            run: $run,
            execution: $execution,
            manifest: [
                'workflow' => 'math',
                'condition' => 'primary',
            ],
            runtimeContext: ['validation_policy' => []],
            terminalState: ['user_goal_status' => 'COMPLETED'],
            artifactSummary: ['evaluation' => ['primary_metric_name' => 'workflow_success_rate', 'primary_metric_pass' => true]],
            shadowLogs: [
                [
                    'id' => 1,
                    'entry_id' => $binaryEntryId,
                    'timestamp' => '2026-04-15T00:00:00+00:00',
                    'prompt_payload' => '',
                    'tool_call_json' => [],
                    'rag_context' => null,
                    'transition' => 'SESSION_STARTED::test',
                    'message' => 'ok',
                    'saga_event' => 'INIT',
                ],
            ],
            emails: [],
            compensationEntries: [],
            fixturePaths: [],
        );

        $shadowLog = json_decode((string) file_get_contents($path . '/shadow_log.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertIsArray($shadowLog);
        $this->assertSame(Uuid::fromBinary($binaryEntryId)->toRfc4122(), $shadowLog[0]['entry_id']);
    }
}
