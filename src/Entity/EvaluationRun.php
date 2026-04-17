<?php declare(strict_types=1);

namespace App\Entity;

use App\Repository\EvaluationRunRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: EvaluationRunRepository::class)]
class EvaluationRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'uuid', unique: true)]
    private ?Uuid $runId = null;

    #[ORM\Column(length: 50)]
    private string $experimentType = 'baseline';

    #[ORM\Column(length: 100)]
    private string $workflow = 'all';

    #[ORM\Column(length: 50)]
    private string $status = 'PENDING';

    #[ORM\Column]
    private int $requestedRuns = 0;

    #[ORM\Column]
    private int $completedRuns = 0;

    #[ORM\Column(length: 255)]
    private string $llmEndpoint = '';

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $supervisorModel = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $workerModel = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $swapSupervisorModel = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $swapWorkerModel = null;

    #[ORM\Column(length: 64)]
    private string $initialStateFingerprint = '';

    #[ORM\Column]
    private array $summaryMetrics = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRunId(): ?Uuid
    {
        return $this->runId;
    }

    public function setRunId(Uuid $runId): static
    {
        $this->runId = $runId;

        return $this;
    }

    public function getExperimentType(): string
    {
        return $this->experimentType;
    }

    public function setExperimentType(string $experimentType): static
    {
        $this->experimentType = $experimentType;

        return $this;
    }

    public function getWorkflow(): string
    {
        return $this->workflow;
    }

    public function setWorkflow(string $workflow): static
    {
        $this->workflow = $workflow;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getRequestedRuns(): int
    {
        return $this->requestedRuns;
    }

    public function setRequestedRuns(int $requestedRuns): static
    {
        $this->requestedRuns = $requestedRuns;

        return $this;
    }

    public function getCompletedRuns(): int
    {
        return $this->completedRuns;
    }

    public function setCompletedRuns(int $completedRuns): static
    {
        $this->completedRuns = $completedRuns;

        return $this;
    }

    public function getLlmEndpoint(): string
    {
        return $this->llmEndpoint;
    }

    public function setLlmEndpoint(string $llmEndpoint): static
    {
        $this->llmEndpoint = $llmEndpoint;

        return $this;
    }

    public function getSupervisorModel(): ?string
    {
        return $this->supervisorModel;
    }

    public function setSupervisorModel(?string $supervisorModel): static
    {
        $this->supervisorModel = $supervisorModel;

        return $this;
    }

    public function getWorkerModel(): ?string
    {
        return $this->workerModel;
    }

    public function setWorkerModel(?string $workerModel): static
    {
        $this->workerModel = $workerModel;

        return $this;
    }

    public function getSwapSupervisorModel(): ?string
    {
        return $this->swapSupervisorModel;
    }

    public function setSwapSupervisorModel(?string $swapSupervisorModel): static
    {
        $this->swapSupervisorModel = $swapSupervisorModel;

        return $this;
    }

    public function getSwapWorkerModel(): ?string
    {
        return $this->swapWorkerModel;
    }

    public function setSwapWorkerModel(?string $swapWorkerModel): static
    {
        $this->swapWorkerModel = $swapWorkerModel;

        return $this;
    }

    public function getInitialStateFingerprint(): string
    {
        return $this->initialStateFingerprint;
    }

    public function setInitialStateFingerprint(string $initialStateFingerprint): static
    {
        $this->initialStateFingerprint = $initialStateFingerprint;

        return $this;
    }

    public function getSummaryMetrics(): array
    {
        return $this->summaryMetrics;
    }

    public function setSummaryMetrics(array $summaryMetrics): static
    {
        $this->summaryMetrics = $summaryMetrics;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(\DateTimeImmutable $startedAt): static
    {
        $this->startedAt = $startedAt;

        return $this;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?\DateTimeImmutable $completedAt): static
    {
        $this->completedAt = $completedAt;

        return $this;
    }
}
