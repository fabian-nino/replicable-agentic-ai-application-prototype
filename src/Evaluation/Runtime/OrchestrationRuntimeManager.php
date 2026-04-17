<?php declare(strict_types=1);

namespace App\Evaluation\Runtime;

use Symfony\Component\Process\Process;

final class OrchestrationRuntimeManager
{
    private const WEB_PORT = 8000;

    private ?Process $symfonyServerProcess = null;
    private ?Process $systemBootProcess = null;
    private ?string $currentRuntimeFingerprint = null;
    private readonly string $projectDir;
    private readonly string $emailLogPath;

    public function __construct()
    {
        $this->projectDir = dirname(__DIR__, 3);
        $this->emailLogPath = $this->projectDir . '/var/log/sent_emails.log';
    }

    public function __destruct()
    {
        $this->shutdown();
    }

    /**
     * @param array<string, string> $env
     */
    public function ensureStarted(array $env): void
    {
        $fingerprint = hash('sha256', json_encode($env, JSON_THROW_ON_ERROR));

        if ($this->currentRuntimeFingerprint === $fingerprint && $this->isHealthy()) {
            return;
        }

        $this->shutdown();
        $this->requireBinary('symfony');
        $this->stopSymfonyServer($env);
        $this->startSymfonyServer($env);
        $this->startSystemBoot($env);
        $this->currentRuntimeFingerprint = $fingerprint;
    }

    public function shutdown(): void
    {
        if ($this->systemBootProcess instanceof Process) {
            $this->systemBootProcess->stop(5, \SIGINT);
            $this->systemBootProcess = null;
        }

        if ($this->symfonyServerProcess instanceof Process) {
            $this->symfonyServerProcess->stop(5, \SIGINT);
            $this->symfonyServerProcess = null;
        }

        $this->currentRuntimeFingerprint = null;
    }

    public function resetEmailLog(): void
    {
        $directory = dirname($this->emailLogPath);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents($this->emailLogPath, '');
    }

    public function readEmailLog(): string
    {
        if (!is_file($this->emailLogPath)) {
            return '';
        }

        return (string) file_get_contents($this->emailLogPath);
    }

    public function extractLastEmailBlock(): ?string
    {
        $contents = $this->readEmailLog();
        if ($contents === '') {
            return null;
        }

        $blocks = preg_split('/(?=^=== EMAIL SENT AT)/m', $contents);
        if (!is_array($blocks) || $blocks === []) {
            return null;
        }

        $last = trim((string) end($blocks));
        return $last === '' ? null : $last;
    }

    /**
     * @param array<string, string> $env
     */
    private function startSymfonyServer(array $env): void
    {
        $this->symfonyServerProcess = new Process(
            ['symfony', 'serve', '--no-tls', '--port=' . self::WEB_PORT],
            $this->projectDir,
            $env
        );
        $this->symfonyServerProcess->setTimeout(null);
        $this->symfonyServerProcess->start();

        usleep(500000);

        if (!$this->symfonyServerProcess->isRunning()) {
            $output = $this->symfonyServerProcess->getOutput() . $this->symfonyServerProcess->getErrorOutput();
            throw new \RuntimeException("Symfony server exited before startup.\n" . $output);
        }

        $this->waitForPort('127.0.0.1', self::WEB_PORT, 20);
    }

    /**
     * @param array<string, string> $env
     */
    private function startSystemBoot(array $env): void
    {
        $this->systemBootProcess = new Process(
            [PHP_BINARY, 'bin/console', 'system:boot'],
            $this->projectDir,
            $env
        );
        $this->systemBootProcess->setTimeout(null);
        $this->systemBootProcess->start();

        $this->waitForOutput(
            $this->systemBootProcess,
            'All workers running in parallel',
            60,
            'system:boot did not finish initializing in time.'
        );
    }

    /**
     * @param array<string, string> $env
     */
    private function stopSymfonyServer(array $env): void
    {
        $process = new Process(
            ['symfony', 'server:stop', '--port=' . self::WEB_PORT],
            $this->projectDir,
            $env
        );
        $process->run();
    }

    private function isHealthy(): bool
    {
        if (!$this->symfonyServerProcess instanceof Process || !$this->systemBootProcess instanceof Process) {
            return false;
        }

        return $this->symfonyServerProcess->isRunning() && $this->systemBootProcess->isRunning();
    }

    private function requireBinary(string $binary): void
    {
        $process = new Process(['sh', '-lc', "command -v {$binary}"]);
        $process->run();

        if ($process->getExitCode() !== 0) {
            throw new \RuntimeException("Required binary $binary is not available.");
        }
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
                throw new \RuntimeException($failureMessage . "\nProcess exited early.\n" . $output);
            }

            usleep(250000);
        }

        throw new \RuntimeException($failureMessage . "\nCurrent output:\n" . $process->getOutput() . $process->getErrorOutput());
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

        throw new \RuntimeException("Timed out waiting for $host:$port to become available.");
    }
}
