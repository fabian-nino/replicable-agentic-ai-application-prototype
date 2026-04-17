<?php declare(strict_types=1);

namespace App\Layers\Operative\Process;

use App\Interfaces\ProcessRunnerInterface;

class ProcessRunner implements ProcessRunnerInterface
{
    private $process = null;
    private array $pipes = [];

    public function start(string $command, ?string $workingDirectory = null): void
    {
        $descriptorspec = [
            ['pipe', 'r'],  // STDIN
            ['pipe', 'w'],  // STDOUT
            ['pipe', 'w']   // STDERR
        ];

        $this->process = proc_open($command, $descriptorspec, $this->pipes, $workingDirectory);

        if (!is_resource($this->process)) {
            throw new \RuntimeException("Failed to start the process: $command");
        }

        stream_set_blocking($this->pipes[1], false);
        stream_set_blocking($this->pipes[2], false);
    }

    public function isRunning(): bool
    {
        if (!is_resource($this->process)) {
            return false;
        }

        return proc_get_status($this->process)['running'];
    }

    public function write(string $payload): void
    {
        if (is_resource($this->process) && isset($this->pipes[0])) {
            fwrite($this->pipes[0], $payload);
            fflush($this->pipes[0]);
        }
    }

    public function read(int $timeoutSeconds = 0): array
    {
        if (!is_resource($this->process)) {
            return ['stdout' => '', 'stderr' => ''];
        }

        $read = [$this->pipes[1], $this->pipes[2]];
        $write = null;
        $except = null;
        $stdout = '';
        $stderr = '';

        try {
            if (stream_select($read, $write, $except, $timeoutSeconds) > 0) {
                foreach ($read as $pipe) {
                    $data = fgets($pipe);
                    if ($data !== false) {
                        if ($pipe === $this->pipes[1]) {
                            $stdout .= $data;
                        } elseif ($pipe === $this->pipes[2]) {
                            $stderr .= $data;
                        }
                    }
                }
            }
        } catch (\Exception $e) {
        }

        return ['stdout' => $stdout, 'stderr' => $stderr];
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            fclose($this->pipes[0]);
            fclose($this->pipes[1]);
            fclose($this->pipes[2]);
            proc_close($this->process);
            $this->process = null;
            $this->pipes = [];
        }
    }
}