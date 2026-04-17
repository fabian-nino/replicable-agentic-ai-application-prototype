<?php declare(strict_types=1);

namespace App\Tests\System;

use App\Entity\GlobalState;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

#[Group("Test-01")]
#[WithEnvironmentVariable('APP_ENV', 'test')]
#[WithEnvironmentVariable('DATABASE_URL', 'sqlite:///' . self::FIXTURE_DATABASE_PATH)]
#[WithEnvironmentVariable('DEFAULT_URI', 'http://localhost')]
#[WithEnvironmentVariable('KERNEL_CLASS', 'App\Kernel')]
class GlobalStateInvariantTest extends KernelTestCase
{
    private const FIXTURE_DATABASE_PATH = __DIR__ . '/../Layers/Operative/QuickBooks/agentic_ai_prototype_2026-04-12.sqlite3';

    private ?string $fixtureBackupPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupAndPrepareFixtureDatabase();

        self::bootKernel();
    }

    public function testSagaCoordinatorIsTheRuntimeWritePathForGlobalState(): void
    {
        $sessionId = Uuid::v4();

        /** @var SagaExecutionCoordinatorInterface $sec */
        $sec = static::getContainer()->get(SagaExecutionCoordinatorInterface::class);
        /** @var GlobalState|null $state */
        $state = static::getContainer()->get('doctrine')->getRepository(GlobalState::class)->findOneBy([
            'sessionId' => $sessionId,
        ]);

        $this->assertNull($state, 'Expected no GlobalState row before the Saga session starts.');

        $sec->startSession($sessionId, 'Invariant state management test');

        /** @var GlobalState $state */
        $state = static::getContainer()->get('doctrine')->getRepository(GlobalState::class)->findOneBy([
            'sessionId' => $sessionId,
        ]);

        $this->assertInstanceOf(GlobalState::class, $state);
        $this->assertSame([], $state->getPendingTasks());
        $this->assertSame([], $state->getExecutedTasks());
        $this->assertSame([], $state->getCurrentArtifacts());
        $this->assertFalse($state->getIsLocked());

        $pendingTasks = [[
            'step_id' => 'step_research',
            'persona' => 'researcher',
            'goal' => 'Research the requested topic',
            'depends_on' => [],
            'status' => 'PENDING',
        ]];

        $sec->updateGlobalState(
            sessionId: $sessionId,
            pendingTasks: $pendingTasks,
            executedTasks: [],
            artifacts: []
        );

        /** @var GlobalState $state */
        $state = static::getContainer()->get('doctrine')->getRepository(GlobalState::class)->findOneBy([
            'sessionId' => $sessionId,
        ]);

        $this->assertSame($pendingTasks, $state->getPendingTasks());
        $this->assertSame([], $state->getExecutedTasks());
        $this->assertSame([], $state->getCurrentArtifacts());

        $executedTask = [[
            'step_id' => 'step_research',
            'persona' => 'researcher',
            'goal' => 'Research the requested topic',
            'depends_on' => [],
            'status' => 'SUCCESS',
            'artifact' => 'Top result collected',
        ]];

        $artifacts = ['Top result collected'];

        $sec->updateGlobalState(
            sessionId: $sessionId,
            pendingTasks: [],
            executedTasks: $executedTask,
            artifacts: $artifacts
        );

        /** @var GlobalState $state */
        $state = static::getContainer()->get('doctrine')->getRepository(GlobalState::class)->findOneBy([
            'sessionId' => $sessionId,
        ]);

        $this->assertSame([], $state->getPendingTasks());
        $this->assertSame($executedTask, $state->getExecutedTasks());
        $this->assertSame($artifacts, $state->getCurrentArtifacts());
    }

    public function testNonSagaLayersDoNotDirectlyReferenceGlobalStateWriteModel(): void
    {
        $layersRoot = dirname(__DIR__, 2) . '/src/Layers';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($layersRoot));
        $violations = [];

        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
                continue;
            }

            $path = $fileInfo->getPathname();

            if (str_contains($path, '/Layers/Saga/')) {
                continue;
            }

            $contents = file_get_contents($path);
            if (!is_string($contents)) {
                self::fail(sprintf('Failed to read layer source file: %s', $path));
            }

            if (
                str_contains($contents, 'App\Entity\GlobalState') ||
                str_contains($contents, 'GlobalState::class') ||
                str_contains($contents, 'App\Repository\GlobalStateRepository') ||
                str_contains($contents, 'GlobalStateRepository')
            ) {
                $violations[] = str_replace(dirname(__DIR__, 2) . '/', '', $path);
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Non-Saga layers must not directly reference the mutable GlobalState model or repository.\nViolations: " . implode(', ', $violations)
        );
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
        $backupPath = tempnam(sys_get_temp_dir(), 'global-state-invariant-');
        if ($backupPath === false) {
            self::fail('Failed to allocate a backup path for the SQLite fixture.');
        }

        if (!copy(self::FIXTURE_DATABASE_PATH, $backupPath)) {
            self::fail('Failed to back up the SQLite fixture database.');
        }

        $this->fixtureBackupPath = $backupPath;

        $pdo = new PDO('sqlite:' . self::FIXTURE_DATABASE_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $pdo->exec('DROP TABLE IF EXISTS compensation_journal_entry');
        $pdo->exec('DROP TABLE IF EXISTS user_goal');
        $pdo->exec('DROP TABLE IF EXISTS global_state');
        $pdo->exec('DROP TABLE IF EXISTS shadow_log_entry');
        $pdo->exec('DROP TABLE IF EXISTS registered_clients');
        $pdo->exec('DROP TABLE IF EXISTS agent_card');

        $pdo->exec(
            'CREATE TABLE user_goal (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                goal_id BLOB NOT NULL UNIQUE,
                description CLOB NOT NULL,
                initiator VARCHAR(100) NOT NULL,
                current_status VARCHAR(50) NOT NULL
            )'
        );

        $pdo->exec(
            'CREATE TABLE global_state (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                session_id BLOB NOT NULL UNIQUE,
                executed_tasks CLOB NOT NULL,
                pending_tasks CLOB NOT NULL,
                current_artifacts CLOB NOT NULL,
                is_locked BOOLEAN NOT NULL
            )'
        );

        $pdo->exec(
            'CREATE TABLE shadow_log_entry (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                entry_id BLOB NOT NULL UNIQUE,
                timestamp DATETIME NOT NULL,
                prompt_payload CLOB NOT NULL,
                tool_call_json CLOB NOT NULL,
                rag_context CLOB DEFAULT NULL,
                transition VARCHAR(255) NOT NULL,
                message CLOB NOT NULL,
                saga_event VARCHAR(255) NOT NULL
            )'
        );

        $pdo->exec(
            'CREATE TABLE registered_clients (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                client_id VARCHAR(255) NOT NULL,
                tools CLOB NOT NULL
            )'
        );

        $pdo->exec(
            'CREATE TABLE compensation_journal_entry (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                session_id BLOB NOT NULL,
                step_id VARCHAR(255) NOT NULL,
                target_system VARCHAR(100) NOT NULL,
                action_type VARCHAR(100) NOT NULL,
                compensator_tool VARCHAR(100) NOT NULL,
                compensator_payload CLOB NOT NULL,
                metadata CLOB NOT NULL,
                compensation_status VARCHAR(50) NOT NULL,
                created_at DATETIME NOT NULL,
                compensated_at DATETIME DEFAULT NULL,
                failure_reason CLOB DEFAULT NULL
            )'
        );
        $pdo->exec('CREATE INDEX idx_compensation_session_status ON compensation_journal_entry (session_id, compensation_status)');

        $pdo->exec(
            'CREATE TABLE agent_card (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                identity VARCHAR(255) NOT NULL,
                service_endpoint VARCHAR(255) NOT NULL,
                skills CLOB NOT NULL,
                behavior_template CLOB DEFAULT NULL
            )'
        );
    }
}
