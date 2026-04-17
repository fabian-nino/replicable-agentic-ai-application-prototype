<?php declare(strict_types=1);

namespace App\Tests\System;

use App\Evaluation\EvaluationHarness;
use App\Evaluation\ScenarioExecutorInterface;
use App\Evaluation\WorkflowDefinition;
use App\Entity\EvaluationExecution;
use App\Entity\EvaluationRun;
use App\Repository\EvaluationComparisonRepository;
use App\Repository\EvaluationExecutionRepository;
use App\Repository\EvaluationRunRepository;
use Doctrine\ORM\EntityManagerInterface;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Uuid;

#[Group('Test-06')]
#[WithEnvironmentVariable('APP_ENV', 'test')]
#[WithEnvironmentVariable('DATABASE_URL', 'sqlite:///' . self::FIXTURE_DATABASE_PATH)]
#[WithEnvironmentVariable('DEFAULT_URI', 'http://localhost')]
#[WithEnvironmentVariable('KERNEL_CLASS', 'App\Kernel')]
final class EvaluationHarnessPersistenceTest extends KernelTestCase
{
    private const FIXTURE_DATABASE_PATH = __DIR__ . '/../Layers/Operative/QuickBooks/agentic_ai_prototype_2026-04-12.sqlite3';

    private ?string $fixtureBackupPath = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupAndPrepareFixtureDatabase();
        self::bootKernel();

        $entityManager = static::getContainer()->get('doctrine')->getManager();
        static::getContainer()->set(ScenarioExecutorInterface::class, new class($entityManager) implements ScenarioExecutorInterface {
            public function __construct(private readonly EntityManagerInterface $entityManager) {}

            public function execute(EvaluationRun $run, WorkflowDefinition $workflow, int $ordinal, string $modelSlot, array $runtimeConfig, int $timeoutSeconds = 180): EvaluationExecution
            {
                $execution = new EvaluationExecution();
                $execution->setExecutionId(Uuid::v4())
                    ->setEvaluationRun($run)
                    ->setOrdinalPosition($ordinal)
                    ->setModelSlot($modelSlot)
                    ->setWorkflow($workflow->name)
                    ->setObjective($workflow->objective)
                    ->setExecutionStatus('COMPLETED')
                    ->setUserGoalStatus('PROCESSING')
                    ->setTerminalState([
                        'user_goal_status' => 'PROCESSING',
                        'pending_tasks' => [],
                        'executed_tasks' => [['step_id' => 'step_1', 'status' => 'SUCCESS']],
                        'current_artifacts' => ['3000'],
                        'is_locked' => false,
                        'shadow_log' => ['count' => 1],
                    ])
                    ->setTerminalStateFingerprint('terminal-fingerprint')
                    ->setArtifactSummary(['artifacts' => ['3000'], 'rollback_triggered' => false])
                    ->setArtifactFingerprint('artifact-fingerprint')
                    ->setShadowLogCount(1)
                    ->setRollbackTriggered(false)
                    ->setSchemaConformant(true)
                    ->setSemanticConformant(true)
                    ->setStartedAt(new \DateTimeImmutable())
                    ->setCompletedAt(new \DateTimeImmutable());

                $this->entityManager->persist($execution);
                $this->entityManager->flush();

                return $execution;
            }
        });
    }

    public function testEvaluateCommandPersistsRunExecutionAndComparisonRows(): void
    {
        $application = new Application(self::$kernel);
        $command = $application->find('masdr3a:evaluate');
        $tester = new CommandTester($command);

        $exitCode = $tester->execute([
            '--experiment' => 'baseline',
            '--workflow' => 'math',
            '--runs' => 2,
        ]);

        $this->assertSame(0, $exitCode, $tester->getDisplay());
        $this->assertCount(1, static::getContainer()->get(EvaluationRunRepository::class)->findAll());
        $this->assertCount(2, static::getContainer()->get(EvaluationExecutionRepository::class)->findAll());
        $this->assertGreaterThanOrEqual(1, count(static::getContainer()->get(EvaluationComparisonRepository::class)->findAll()));
    }

    protected function tearDown(): void
    {
        if (self::$kernel !== null) {
            static::ensureKernelShutdown();
        }

        if ($this->fixtureBackupPath !== null && file_exists($this->fixtureBackupPath)) {
            copy($this->fixtureBackupPath, self::FIXTURE_DATABASE_PATH);
            @unlink($this->fixtureBackupPath);
            $this->fixtureBackupPath = null;
        }

        parent::tearDown();
    }

    private function backupAndPrepareFixtureDatabase(): void
    {
        $backupPath = tempnam(sys_get_temp_dir(), 'evaluation-harness-');
        if ($backupPath === false) {
            self::fail('Failed to allocate a backup path for the SQLite fixture.');
        }

        if (!copy(self::FIXTURE_DATABASE_PATH, $backupPath)) {
            self::fail('Failed to back up the SQLite fixture database.');
        }

        $this->fixtureBackupPath = $backupPath;

        $pdo = new PDO('sqlite:' . self::FIXTURE_DATABASE_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $pdo->exec('DROP TABLE IF EXISTS evaluation_comparison');
        $pdo->exec('DROP TABLE IF EXISTS evaluation_execution');
        $pdo->exec('DROP TABLE IF EXISTS evaluation_run');

        $pdo->exec(
            'CREATE TABLE evaluation_run (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                run_id BLOB NOT NULL UNIQUE,
                experiment_type VARCHAR(50) NOT NULL,
                workflow VARCHAR(100) NOT NULL,
                status VARCHAR(50) NOT NULL,
                requested_runs INTEGER NOT NULL,
                completed_runs INTEGER NOT NULL,
                llm_endpoint VARCHAR(255) NOT NULL,
                supervisor_model VARCHAR(255) DEFAULT NULL,
                worker_model VARCHAR(255) DEFAULT NULL,
                swap_supervisor_model VARCHAR(255) DEFAULT NULL,
                swap_worker_model VARCHAR(255) DEFAULT NULL,
                initial_state_fingerprint VARCHAR(64) NOT NULL,
                summary_metrics CLOB NOT NULL,
                notes CLOB DEFAULT NULL,
                started_at DATETIME NOT NULL,
                completed_at DATETIME DEFAULT NULL
            )'
        );

        $pdo->exec(
            'CREATE TABLE evaluation_execution (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                evaluation_run_id INTEGER NOT NULL,
                execution_id BLOB NOT NULL UNIQUE,
                session_id BLOB DEFAULT NULL,
                ordinal_position INTEGER NOT NULL,
                model_slot VARCHAR(25) NOT NULL,
                objective CLOB NOT NULL,
                workflow VARCHAR(100) NOT NULL,
                execution_status VARCHAR(50) NOT NULL,
                user_goal_status VARCHAR(50) DEFAULT NULL,
                terminal_state CLOB NOT NULL,
                terminal_state_fingerprint VARCHAR(64) NOT NULL,
                artifact_summary CLOB NOT NULL,
                artifact_fingerprint VARCHAR(64) DEFAULT NULL,
                shadow_log_count INTEGER NOT NULL,
                rollback_triggered BOOLEAN NOT NULL,
                schema_conformant BOOLEAN NOT NULL,
                semantic_conformant BOOLEAN NOT NULL,
                started_at DATETIME NOT NULL,
                completed_at DATETIME DEFAULT NULL,
                failure_reason CLOB DEFAULT NULL
            )'
        );

        $pdo->exec(
            'CREATE TABLE evaluation_comparison (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                evaluation_run_id INTEGER NOT NULL,
                comparison_type VARCHAR(50) NOT NULL,
                compared_executions CLOB NOT NULL,
                metric_name VARCHAR(100) NOT NULL,
                metric_value VARCHAR(50) NOT NULL,
                details CLOB NOT NULL
            )'
        );
    }
}
