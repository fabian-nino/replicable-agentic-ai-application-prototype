<?php declare(strict_types=1);

namespace App\Tests\System;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

#[Group('system')]
#[Group("Test-00")]
class SystemWorkflowTest extends TestCase
{
    private const WEB_PORT = 8000;
    private const LLM_ENDPOINT = 'http://localhost:11434/api/chat';

    private ?Process $symfonyServerProcess = null;
    private ?Process $systemBootProcess = null;
    private string $databaseUrl;
    private string $projectDir;
    private string $emailLogPath;
    private ?string $emailLogBackupPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->projectDir = dirname(__DIR__, 2);
        $this->emailLogPath = $this->projectDir . '/var/log/sent_emails.log';
        $this->databaseUrl = $this->resolveSystemDatabaseUrl();

        $this->requireBinary('symfony');
        $this->requireLocalEndpoint(self::LLM_ENDPOINT);

        $this->backupEmailLog();
        $this->resetEmailLog();

        $this->stopSymfonyServer();
        $this->startSymfonyServer();
        $this->startSystemBoot();
    }

    public function testRealRunningMathAndEmailWorkflows(): void
    {
        $mathOutput = $this->runOrchestrateCommand('1000+2000', 120);

        $match = preg_match('/\b3000\b/', $mathOutput);
        $this->assertSame(1, $match, 'Expected the math orchestration output to mention 3000.');
        $this->resetEmailLog();

        $emailObjective = 'email fabian@example.com a summary of the #1 top news in hacker news';
        $emailOutput = $this->runOrchestrateCommand($emailObjective, 180);

        $match = preg_match('/\bsuccessfully\s+completed\s+all\s+tasks\b/i', $emailOutput);
        $this->assertSame(1, $match, 'Expected the email orchestration output to mention success or completion.');;

        $emailLogContents = $this->waitForEmailLogEntry(60);
        $this->assertStringContainsString('TO: fabian@example.com', $emailLogContents);
        $this->assertMatchesRegularExpression('/SUBJECT:\s+.+/i', $emailLogContents, 'Expected a subject line in the email log.');
        $this->assertMatchesRegularExpression('/BODY:\n.+/s', $emailLogContents, 'Expected a non-empty email body.');

        $lastEmailBlock = $this->extractLastEmailBlock($emailLogContents);
        $this->assertNotSame('', trim($lastEmailBlock), 'Expected to capture the last email block.');
        $this->assertStringContainsString('fabian@example.com', $lastEmailBlock);
    }

    protected function tearDown(): void
    {
        if ($this->systemBootProcess instanceof Process) {
            $this->systemBootProcess->stop(5, \SIGINT);
            $this->systemBootProcess = null;
        }

        if ($this->symfonyServerProcess instanceof Process) {
            $this->symfonyServerProcess->stop(5, \SIGINT);
            $this->symfonyServerProcess = null;
        }

        $this->stopSymfonyServer();
        $this->restoreEmailLog();

        parent::tearDown();
    }

    private function startSymfonyServer(): void
    {
        $this->symfonyServerProcess = new Process([
            'symfony',
            'serve',
            '--no-tls',
            '--port=' . self::WEB_PORT,
        ], $this->projectDir, $this->baseEnvironment());
        $this->symfonyServerProcess->setTimeout(null);
        $this->symfonyServerProcess->start();

        usleep(500000);

        if (!$this->symfonyServerProcess->isRunning()) {
            $output = $this->symfonyServerProcess->getOutput() . $this->symfonyServerProcess->getErrorOutput();
            $this->fail("Symfony server exited before it started listening.\n" . $output);
        }

        $this->waitForPort('127.0.0.1', self::WEB_PORT, 20);
    }

    private function stopSymfonyServer(): void
    {
        $process = new Process([
            'symfony',
            'server:stop',
            '--port=' . self::WEB_PORT,
        ], $this->projectDir, $this->baseEnvironment());
        $process->run();
    }

    private function startSystemBoot(): void
    {
        $this->systemBootProcess = new Process(
            [PHP_BINARY, 'bin/console', 'system:boot'],
            $this->projectDir,
            $this->baseEnvironment()
        );
        $this->systemBootProcess->setTimeout(null);
        $this->systemBootProcess->start();

        $this->waitForOutput(
            $this->systemBootProcess,
            'All workers running in parallel',
            60,
            'system:boot did not finish initializing the worker fleet in time.'
        );
    }

    private function runOrchestrateCommand(string $objective, int $timeoutSeconds): string
    {
        echo "Running orchestrate command: masdr3a:orchestrate {$objective}\n";
        $process = new Process(
            [PHP_BINARY, 'bin/console', 'masdr3a:orchestrate', $objective],
            $this->projectDir,
            $this->baseEnvironment()
        );
        $process->setTimeout($timeoutSeconds);
        $process->run();

        $output = $process->getOutput() . $process->getErrorOutput();

        $this->assertSame(
            0,
            $process->getExitCode(),
            "masdr3a:orchestrate failed for objective '{$objective}'.\n{$output}"
        );

        return $output;
    }

    private function waitForEmailLogEntry(int $timeoutSeconds): string
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            if (is_file($this->emailLogPath)) {
                $contents = (string) file_get_contents($this->emailLogPath);
                if (str_contains($contents, '=== EMAIL SENT AT')) {
                    return $contents;
                }
            }

            usleep(250000);
        }

        $this->fail('Timed out waiting for sent_emails.log to contain a real email entry.');
    }

    private function waitForOutput(Process $process, string $needle, int $timeoutSeconds, string $failureMessage): void
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            $output = $process->getOutput() . $process->getErrorOutput();

            if (str_contains($output, $needle)) {
                return;
            }

            if (!$process->isRunning()) {
                $this->fail($failureMessage . "\nProcess exited early.\n" . $output);
            }

            usleep(250000);
        }

        $this->fail($failureMessage . "\nCurrent output:\n" . $process->getOutput() . $process->getErrorOutput());
    }

    private function waitForPort(string $host, int $port, int $timeoutSeconds): void
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 1);
            if (is_resource($socket)) {
                fclose($socket);
                return;
            }
            usleep(250000);
        }

        $this->fail("Timed out waiting for {$host}:{$port} to become available.");
    }

    private function requireBinary(string $binary): void
    {
        $process = new Process(['sh', '-lc', "command -v {$binary}"]);
        $process->run();

        if ($process->getExitCode() !== 0) {
            self::markTestSkipped("Required binary '{$binary}' is not available.");
        }
    }

    private function requireLocalEndpoint(string $url): void
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '127.0.0.1';
        $port = (int) ($parts['port'] ?? 80);

        $socket = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, 1);
        if (!is_resource($socket)) {
            self::markTestSkipped("Required local endpoint '{$url}' is not reachable.");
        }
        fclose($socket);
    }

    private function baseEnvironment(): array
    {
        return [
            'APP_ENV' => 'dev',
            'APP_DEBUG' => $_ENV['APP_DEBUG'] ?? '1',
            'DATABASE_URL' => $this->databaseUrl,
            'DEFAULT_URI' => 'http://127.0.0.1:' . self::WEB_PORT,
            'PATH' => getenv('PATH') ?: '',
        ];
    }

    private function resolveSystemDatabaseUrl(): string
    {
        $candidates = [
            $_ENV['DATABASE_URL'] ?? null,
            $_SERVER['DATABASE_URL'] ?? null,
            getenv('DATABASE_URL') ?: null,
            $this->extractDatabaseUrlFromEnvFile($this->projectDir . '/.env.local'),
            $this->extractDatabaseUrlFromEnvFile($this->projectDir . '/.env.dev.local'),
            $this->extractDatabaseUrlFromEnvFile($this->projectDir . '/.env.dev'),
        ];

        foreach ($candidates as $candidate) {
            if (!is_string($candidate)) {
                continue;
            }

            $databaseUrl = trim($candidate);

            if (
                $databaseUrl === ''
                || str_contains($databaseUrl, '!ChangeMe!')
                || str_contains($databaseUrl, '%kernel.project_dir%')
                || str_contains($databaseUrl, 'tests/Layers/Operative/QuickBooks/')
            ) {
                continue;
            }

            return $databaseUrl;
        }

        self::markTestSkipped('A real dev DATABASE_URL could not be resolved for the system workflow test.');
    }

    private function extractDatabaseUrlFromEnvFile(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }

        $contents = (string) file_get_contents($path);
        if ($contents === '') {
            return null;
        }

        if (!preg_match('/^DATABASE_URL=(.+)$/m', $contents, $matches)) {
            return null;
        }

        return trim($matches[1], "\"' \t");
    }

    private function backupEmailLog(): void
    {
        if (!is_file($this->emailLogPath)) {
            return;
        }

        $backupPath = tempnam(sys_get_temp_dir(), 'sent-emails-backup-');
        if ($backupPath === false) {
            $this->fail('Failed to allocate a backup path for sent_emails.log.');
        }

        if (!copy($this->emailLogPath, $backupPath)) {
            $this->fail('Failed to back up sent_emails.log.');
        }

        $this->emailLogBackupPath = $backupPath;
    }

    private function restoreEmailLog(): void
    {
        if ($this->emailLogBackupPath !== null && is_file($this->emailLogBackupPath)) {
            copy($this->emailLogBackupPath, $this->emailLogPath);
            @unlink($this->emailLogBackupPath);
            $this->emailLogBackupPath = null;
            return;
        }

        if (is_file($this->emailLogPath)) {
            @unlink($this->emailLogPath);
        }
    }

    private function resetEmailLog(): void
    {
        if (is_file($this->emailLogPath)) {
            @unlink($this->emailLogPath);
        }
    }

    private function extractLastEmailBlock(string $logContents): string
    {
        $blocks = preg_split('/(?==== EMAIL SENT AT)/', trim($logContents));
        if (!is_array($blocks) || $blocks === []) {
            return '';
        }

        return trim((string) end($blocks));
    }
}
