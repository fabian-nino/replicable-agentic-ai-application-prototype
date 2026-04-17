<?php declare(strict_types=1);

namespace App\Service;

final class LlmRuntimeConfig
{
    private ?string $overrideEndpoint = null;
    private ?string $overrideSupervisorModel = null;
    private ?string $overrideWorkerModel = null;

    public function __construct(
        private readonly string $defaultEndpoint,
        private readonly string $defaultSupervisorModel,
        private readonly string $defaultWorkerModel,
    ) {}

    public function applyOverrides(?string $endpoint = null, ?string $supervisorModel = null, ?string $workerModel = null): void
    {
        $this->overrideEndpoint = $endpoint;
        $this->overrideSupervisorModel = $supervisorModel;
        $this->overrideWorkerModel = $workerModel;
    }

    public function clearOverrides(): void
    {
        $this->overrideEndpoint = null;
        $this->overrideSupervisorModel = null;
        $this->overrideWorkerModel = null;
    }

    public function getEndpoint(): string
    {
        return $this->overrideEndpoint ?? $this->defaultEndpoint;
    }

    public function getSupervisorModel(): string
    {
        return $this->overrideSupervisorModel ?? $this->defaultSupervisorModel;
    }

    public function getWorkerModel(): string
    {
        return $this->overrideWorkerModel ?? $this->defaultWorkerModel;
    }

    /**
     * @return array{endpoint: string, supervisor_model: string, worker_model: string}
     */
    public function snapshot(): array
    {
        return [
            'endpoint' => $this->getEndpoint(),
            'supervisor_model' => $this->getSupervisorModel(),
            'worker_model' => $this->getWorkerModel(),
        ];
    }
}
