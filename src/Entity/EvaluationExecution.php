<?php declare(strict_types=1);

namespace App\Entity;

use App\Repository\EvaluationExecutionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: EvaluationExecutionRepository::class)]
class EvaluationExecution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'uuid', unique: true)]
    private ?Uuid $executionId = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?EvaluationRun $evaluationRun = null;

    #[ORM\Column]
    private int $ordinalPosition = 0;

    #[ORM\Column(length: 25)]
    private string $modelSlot = 'primary';

    #[ORM\Column(type: 'uuid', nullable: true)]
    private ?Uuid $sessionId = null;

    #[ORM\Column(type: Types::TEXT)]
    private string $objective = '';

    #[ORM\Column(length: 100)]
    private string $workflow = '';

    #[ORM\Column(length: 50)]
    private string $executionStatus = 'PENDING';

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $userGoalStatus = null;

    #[ORM\Column]
    private array $terminalState = [];

    #[ORM\Column(length: 64)]
    private string $terminalStateFingerprint = '';

    #[ORM\Column]
    private array $artifactSummary = [];

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $artifactFingerprint = null;

    #[ORM\Column]
    private int $shadowLogCount = 0;

    #[ORM\Column]
    private bool $rollbackTriggered = false;

    #[ORM\Column]
    private bool $schemaConformant = false;

    #[ORM\Column]
    private bool $semanticConformant = false;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $failureReason = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getExecutionId(): ?Uuid
    {
        return $this->executionId;
    }

    public function setExecutionId(Uuid $executionId): static
    {
        $this->executionId = $executionId;

        return $this;
    }

    public function getEvaluationRun(): ?EvaluationRun
    {
        return $this->evaluationRun;
    }

    public function setEvaluationRun(?EvaluationRun $evaluationRun): static
    {
        $this->evaluationRun = $evaluationRun;

        return $this;
    }

    public function getOrdinalPosition(): int
    {
        return $this->ordinalPosition;
    }

    public function setOrdinalPosition(int $ordinalPosition): static
    {
        $this->ordinalPosition = $ordinalPosition;

        return $this;
    }

    public function getModelSlot(): string
    {
        return $this->modelSlot;
    }

    public function setModelSlot(string $modelSlot): static
    {
        $this->modelSlot = $modelSlot;

        return $this;
    }

    public function getSessionId(): ?Uuid
    {
        return $this->sessionId;
    }

    public function setSessionId(?Uuid $sessionId): static
    {
        $this->sessionId = $sessionId;

        return $this;
    }

    public function getObjective(): string
    {
        return $this->objective;
    }

    public function setObjective(string $objective): static
    {
        $this->objective = $objective;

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

    public function getExecutionStatus(): string
    {
        return $this->executionStatus;
    }

    public function setExecutionStatus(string $executionStatus): static
    {
        $this->executionStatus = $executionStatus;

        return $this;
    }

    public function getUserGoalStatus(): ?string
    {
        return $this->userGoalStatus;
    }

    public function setUserGoalStatus(?string $userGoalStatus): static
    {
        $this->userGoalStatus = $userGoalStatus;

        return $this;
    }

    public function getTerminalState(): array
    {
        return $this->terminalState;
    }

    public function setTerminalState(array $terminalState): static
    {
        $this->terminalState = $terminalState;

        return $this;
    }

    public function getTerminalStateFingerprint(): string
    {
        return $this->terminalStateFingerprint;
    }

    public function setTerminalStateFingerprint(string $terminalStateFingerprint): static
    {
        $this->terminalStateFingerprint = $terminalStateFingerprint;

        return $this;
    }

    public function getArtifactSummary(): array
    {
        return $this->artifactSummary;
    }

    public function setArtifactSummary(array $artifactSummary): static
    {
        $this->artifactSummary = $artifactSummary;

        return $this;
    }

    public function getArtifactFingerprint(): ?string
    {
        return $this->artifactFingerprint;
    }

    public function setArtifactFingerprint(?string $artifactFingerprint): static
    {
        $this->artifactFingerprint = $artifactFingerprint;

        return $this;
    }

    public function getShadowLogCount(): int
    {
        return $this->shadowLogCount;
    }

    public function setShadowLogCount(int $shadowLogCount): static
    {
        $this->shadowLogCount = $shadowLogCount;

        return $this;
    }

    public function isRollbackTriggered(): bool
    {
        return $this->rollbackTriggered;
    }

    public function setRollbackTriggered(bool $rollbackTriggered): static
    {
        $this->rollbackTriggered = $rollbackTriggered;

        return $this;
    }

    public function isSchemaConformant(): bool
    {
        return $this->schemaConformant;
    }

    public function setSchemaConformant(bool $schemaConformant): static
    {
        $this->schemaConformant = $schemaConformant;

        return $this;
    }

    public function isSemanticConformant(): bool
    {
        return $this->semanticConformant;
    }

    public function setSemanticConformant(bool $semanticConformant): static
    {
        $this->semanticConformant = $semanticConformant;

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

    public function getFailureReason(): ?string
    {
        return $this->failureReason;
    }

    public function setFailureReason(?string $failureReason): static
    {
        $this->failureReason = $failureReason;

        return $this;
    }
}
