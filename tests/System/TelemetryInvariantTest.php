<?php declare(strict_types=1);

namespace App\Tests\System;

use App\Entity\ShadowLogEntry;
use App\Interfaces\Masdr3aErrorInterface;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Layers\Operative\Event\McpErrorEvent;
use App\Layers\Operative\Event\McpResponseEvent;
use App\Layers\Saga\SagaLogEventLabels;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

#[Group('Test-03')]
#[WithEnvironmentVariable('APP_ENV', 'test')]
#[WithEnvironmentVariable('DATABASE_URL', 'sqlite:///' . self::FIXTURE_DATABASE_PATH)]
#[WithEnvironmentVariable('DEFAULT_URI', 'http://localhost')]
#[WithEnvironmentVariable('KERNEL_CLASS', 'App\Kernel')]
class TelemetryInvariantTest extends KernelTestCase
{
    private const FIXTURE_DATABASE_PATH = __DIR__ . '/../Layers/Operative/QuickBooks/agentic_ai_prototype_2026-04-12.sqlite3';

    private ?string $fixtureBackupPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupAndPrepareFixtureDatabase();

        self::bootKernel();
    }

    public function testSagaCentralizesNormalFailureAndResponseTelemetry(): void
    {
        /** @var SagaExecutionCoordinatorInterface $sec */
        $sec = static::getContainer()->get(SagaExecutionCoordinatorInterface::class);
        $repository = static::getContainer()->get('doctrine')->getRepository(ShadowLogEntry::class);

        $this->assertSame([], $repository->findAll(), 'Expected no telemetry rows before the test begins.');

        $sec->writeToShadowLog(
            sagaEvent: SagaLogEventLabels::LOG,
            promptPayload: 'TELEMETRY_TEST',
            toolCallJson: ['source' => 'system-test', 'type' => 'normal'],
            transition: 'TEST_TELEMETRY_NORMAL',
            message: 'Normal telemetry routed to Saga.'
        );

        $sec->catchError(new class('Telemetry failure routed to Saga.') extends \RuntimeException implements Masdr3aErrorInterface {
        });

        if (method_exists($sec, 'catchResponse')) {
            $sec->catchResponse(new McpResponseEvent([
                'result' => [
                    'content' => [
                        ['text' => 'Telemetry response payload'],
                    ],
                ],
            ]));
        }

        /** @var ShadowLogEntry|null $normalEntry */
        $normalEntry = $repository->findOneBy(['transition' => 'TEST_TELEMETRY_NORMAL']);
        /** @var ShadowLogEntry|null $errorEntry */
        $errorEntry = $repository->findOneBy(['promptPayload' => 'ERROR', 'message' => 'Telemetry failure routed to Saga.']);
        /** @var ShadowLogEntry|null $responseEntry */
        $responseEntry = $repository->findOneBy(['promptPayload' => 'RESPONSE']);

        $this->assertInstanceOf(ShadowLogEntry::class, $normalEntry);
        $this->assertSame(SagaLogEventLabels::LOG, $normalEntry->getSagaEvent());
        $this->assertSame('Normal telemetry routed to Saga.', $normalEntry->getMessage());
        $this->assertSame(['source' => 'system-test', 'type' => 'normal'], $normalEntry->getToolCallJson());

        $this->assertInstanceOf(ShadowLogEntry::class, $errorEntry);
        $this->assertSame(SagaLogEventLabels::ERROR, $errorEntry->getSagaEvent());
        $this->assertSame('ERROR', $errorEntry->getPromptPayload());

        $this->assertInstanceOf(ShadowLogEntry::class, $responseEntry);
        $this->assertSame('RESPONSE', $responseEntry->getPromptPayload());
        $this->assertStringContainsString('Telemetry response payload', $responseEntry->getMessage() ?? '');
    }

    public function testNonSagaLayersDoNotDirectlyReferenceSagaTelemetryStorage(): void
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
                str_contains($contents, 'App\Entity\ShadowLogEntry') ||
                str_contains($contents, 'ShadowLogEntry::class') ||
                str_contains($contents, 'App\Repository\ShadowLogEntryRepository') ||
                str_contains($contents, 'ShadowLogEntryRepository')
            ) {
                $violations[] = str_replace(dirname(__DIR__, 2) . '/', '', $path);
            }
        }

        $this->assertSame(
            [],
            $violations,
            "Non-Saga layers must not directly depend on Saga telemetry storage.\nViolations: " . implode(', ', $violations)
        );
    }

    public function testTelemetryEventsDoNotReenterTheExecutionPipeline(): void
    {
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = static::getContainer()->get(EventDispatcherInterface::class);
        $repository = static::getContainer()->get('doctrine')->getRepository(ShadowLogEntry::class);

        $this->assertSame(0, $this->countRows('shadow_log_entry'));
        $this->assertSame(0, $this->countRows('global_state'));
        $this->assertSame(0, $this->countRows('user_goal'));
        $this->assertSame(0, $this->countRows('a2a_message_bus'));

        $dispatcher->dispatch(new McpResponseEvent([
            'result' => [
                'content' => [
                    ['text' => 'Telemetry should stop at Saga'],
                ],
            ],
        ]));

        $dispatcher->dispatch(new McpErrorEvent(new \RuntimeException('Telemetry failure should stop at Saga')));

        $entries = $repository->findBy([], ['id' => 'ASC']);

        $this->assertCount(2, $entries, 'Expected telemetry events to be persisted by Saga.');
        $this->assertSame('RESPONSE', $entries[0]->getPromptPayload());
        $this->assertStringContainsString('Telemetry should stop at Saga', $entries[0]->getMessage() ?? '');
        $this->assertSame(SagaLogEventLabels::ERROR, $entries[1]->getSagaEvent());
        $this->assertStringContainsString('Telemetry failure should stop at Saga', $entries[1]->getMessage() ?? '');

        $this->assertSame(0, $this->countRows('global_state'), 'Telemetry must not mutate execution state.');
        $this->assertSame(0, $this->countRows('user_goal'), 'Telemetry must not start new orchestration sessions.');
        $this->assertSame(0, $this->countRows('a2a_message_bus'), 'Telemetry must not enqueue new worker tasks.');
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
        $backupPath = tempnam(sys_get_temp_dir(), 'telemetry-invariant-');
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
        $pdo->exec('DROP TABLE IF EXISTS a2a_message_bus');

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
            'CREATE TABLE registered_clients (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                client_id VARCHAR(255) NOT NULL,
                tools CLOB NOT NULL
            )'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS compensation_journal_entry (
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

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS a2a_message_bus (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                body CLOB NOT NULL,
                headers CLOB NOT NULL,
                queue_name VARCHAR(190) NOT NULL,
                created_at DATETIME NOT NULL,
                available_at DATETIME NOT NULL,
                delivered_at DATETIME DEFAULT NULL
            )'
        );
    }

    private function countRows(string $table): int
    {
        $pdo = new PDO('sqlite:' . self::FIXTURE_DATABASE_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $statement = $pdo->query(sprintf('SELECT COUNT(*) FROM %s', $table));

        return (int) $statement->fetchColumn();
    }
}
