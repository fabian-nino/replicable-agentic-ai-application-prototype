<?php declare(strict_types=1);

namespace App\Tests\System;

use App\Entity\CompensationJournalEntry;
use App\Entity\UserGoal;
use App\Interfaces\SagaExecutionCoordinatorInterface;
use App\Layers\Operative\QuickBooksMcpClient;
use App\Registry\McpClientRegistry;
use Doctrine\ORM\EntityManagerInterface;
use PDO;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

#[WithEnvironmentVariable('APP_ENV', 'test')]
#[WithEnvironmentVariable('DATABASE_URL', 'sqlite:///' . self::QUICKBOOKS_FIXTURE_PATH)]
#[WithEnvironmentVariable('DEFAULT_URI', 'http://localhost')]
#[WithEnvironmentVariable('KERNEL_CLASS', 'App\Kernel')]
class DownstreamSystemFailureRollbackIntegrationTest extends KernelTestCase
{
    private const QUICKBOOKS_FIXTURE_PATH = __DIR__ . '/../Layers/Operative/QuickBooks/agentic_ai_prototype_2026-04-12.sqlite3';

    private ?string $fixtureBackupPath = null;
    private ?QuickBooksMcpClient $quickBooksClient = null;
    private ?PDO $sqlite = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupAndPrepareFixtureDatabase();

        self::bootKernel();

        $container = static::getContainer();
        $registry = $container->get(McpClientRegistry::class);

        foreach ($registry->getClients() as $client) {
            if ($client instanceof QuickBooksMcpClient) {
                $this->quickBooksClient = $client;
                break;
            }
        }

        $this->assertInstanceOf(QuickBooksMcpClient::class, $this->quickBooksClient);
        $this->sqlite = new PDO('sqlite:' . self::QUICKBOOKS_FIXTURE_PATH);
        $this->sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->sqlite->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    public function testRollbackDeletesCreatedInvoiceAndMarksJournalEntryCompensated(): void
    {
        $sessionId = Uuid::v4();
        $customerListId = 'codex-drsr-' . substr(str_replace('-', '', $sessionId->toString()), 0, 12);

        /** @var SagaExecutionCoordinatorInterface $sec */
        $sec = static::getContainer()->get(SagaExecutionCoordinatorInterface::class);

        $sec->startSession($sessionId, 'DRSR integration rollback test');

        $this->quickBooksClient?->connect();

        $createResponse = $this->quickBooksClient?->callTool('createCustomer', [
            'list_id' => $customerListId,
            'name' => 'Codex DRSR Customer',
            'company_name' => 'Codex Rollback Co',
            'email' => 'rollback@example.com',
        ]);

        $createPayload = $this->decodeToolPayload($createResponse ?? []);

        $this->assertSame('SUCCESS', $createPayload['status'] ?? null, 'Customer creation should succeed before rollback.');
        $this->assertSame(1, $this->countCustomersByListId($customerListId), 'The created customer should exist before compensation.');

        $compensationAction = $this->decodeCompensationAction($createPayload['compensation_action'] ?? null);

        $sec->recordCompensatingAction(
            sessionId: $sessionId,
            stepId: 'step_create_customer',
            targetSystem: $compensationAction['target_system'],
            actionType: $compensationAction['action_type'],
            compensatorTool: $compensationAction['compensator_tool'],
            compensatorPayload: $compensationAction['compensator_payload'],
            metadata: [
                'source' => 'integration_test',
                'list_id' => $customerListId,
            ]
        );

        $this->quickBooksClient?->disconnect();

        $sec->triggerCompensatingTransaction(
            reason: 'Simulated downstream MCP failure after customer creation.',
            sessionId: $sessionId
        );

        $this->assertSame(0, $this->countCustomersByListId($customerListId), 'The customer should be deleted by compensation.');

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get('doctrine')->getManager();

        $journalRows = $entityManager
            ->getRepository(CompensationJournalEntry::class)
            ->findBy(['sessionId' => $sessionId]);

        $this->assertCount(1, $journalRows, 'Exactly one compensating action should be journaled.');
        $this->assertSame('deleteCustomer', $journalRows[0]->getCompensatorTool());
        $this->assertSame('COMPENSATED', $journalRows[0]->getCompensationStatus());
        $this->assertNull($journalRows[0]->getFailureReason());

        $goal = $entityManager->getRepository(UserGoal::class)->findOneBy(['goalId' => $sessionId]);

        $this->assertInstanceOf(UserGoal::class, $goal);
        $this->assertSame('ROLLED_BACK', $goal->getCurrentStatus());
    }

    protected function tearDown(): void
    {
        if ($this->quickBooksClient !== null) {
            try {
                $this->quickBooksClient->disconnect();
            } catch (\Throwable) {
            }
        }

        $this->sqlite = null;

        if (self::$kernel !== null) {
            $entityManager = static::getContainer()->get('doctrine')->getManager();
            $entityManager->getConnection()->close();
        }

        static::ensureKernelShutdown();

        if ($this->fixtureBackupPath !== null && file_exists($this->fixtureBackupPath)) {
            copy($this->fixtureBackupPath, self::QUICKBOOKS_FIXTURE_PATH);
            @unlink($this->fixtureBackupPath);
            $this->fixtureBackupPath = null;
        }

        parent::tearDown();
    }

    private function backupAndPrepareFixtureDatabase(): void
    {
        $backupPath = tempnam(sys_get_temp_dir(), 'qb-fixture-backup-');
        if ($backupPath === false) {
            self::fail('Failed to allocate a backup path for the QuickBooks fixture.');
        }

        if (!copy(self::QUICKBOOKS_FIXTURE_PATH, $backupPath)) {
            self::fail('Failed to back up the QuickBooks fixture database.');
        }

        $this->fixtureBackupPath = $backupPath;

        $pdo = new PDO('sqlite:' . self::QUICKBOOKS_FIXTURE_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $pdo->exec('DROP TABLE IF EXISTS compensation_journal_entry');
        $pdo->exec('DROP TABLE IF EXISTS user_goal');
        $pdo->exec('DROP TABLE IF EXISTS global_state');
        $pdo->exec('DROP TABLE IF EXISTS shadow_log_entry');
        $pdo->exec('DROP TABLE IF EXISTS registered_clients');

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
    }

    private function decodeToolPayload(array $response): array
    {
        $content = $response['result']['content'][0]['text'] ?? null;
        $decoded = is_string($content) ? json_decode($content, true) : null;

        $this->assertIsArray($decoded, 'Expected an MCP JSON payload. Raw response: ' . json_encode($response));

        return $decoded;
    }

    private function decodeCompensationAction(mixed $compensationAction): array
    {
        $decoded = is_string($compensationAction) ? json_decode($compensationAction, true) : $compensationAction;

        $this->assertIsArray($decoded, 'Expected a JSON-encoded compensation action.');

        return $decoded;
    }

    private function countCustomersByListId(string $listId): int
    {
        $statement = $this->sqlite?->prepare('SELECT COUNT(*) FROM qb_example_customer WHERE ListID = :list_id');
        $statement?->execute(['list_id' => $listId]);

        return (int) $statement?->fetchColumn();
    }
}
