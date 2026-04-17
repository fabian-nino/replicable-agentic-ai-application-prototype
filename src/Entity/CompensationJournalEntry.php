<?php declare(strict_types=1);

namespace App\Entity;

use App\Repository\CompensationJournalEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: CompensationJournalEntryRepository::class)]
#[ORM\Index(columns: ['session_id', 'compensation_status'], name: 'idx_compensation_session_status')]
class CompensationJournalEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'uuid')]
    private ?Uuid $sessionId = null;

    #[ORM\Column(length: 255)]
    private ?string $stepId = null;

    #[ORM\Column(length: 100)]
    private ?string $targetSystem = null;

    #[ORM\Column(length: 100)]
    private ?string $actionType = null;

    #[ORM\Column(length: 100)]
    private ?string $compensatorTool = null;

    #[ORM\Column]
    private array $compensatorPayload = [];

    #[ORM\Column]
    private array $metadata = [];

    #[ORM\Column(length: 50)]
    private string $compensationStatus = 'PENDING';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $compensatedAt = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $failureReason = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSessionId(): ?Uuid
    {
        return $this->sessionId;
    }

    public function setSessionId(Uuid $sessionId): static
    {
        $this->sessionId = $sessionId;

        return $this;
    }

    public function getStepId(): ?string
    {
        return $this->stepId;
    }

    public function setStepId(string $stepId): static
    {
        $this->stepId = $stepId;

        return $this;
    }

    public function getTargetSystem(): ?string
    {
        return $this->targetSystem;
    }

    public function setTargetSystem(string $targetSystem): static
    {
        $this->targetSystem = $targetSystem;

        return $this;
    }

    public function getActionType(): ?string
    {
        return $this->actionType;
    }

    public function setActionType(string $actionType): static
    {
        $this->actionType = $actionType;

        return $this;
    }

    public function getCompensatorTool(): ?string
    {
        return $this->compensatorTool;
    }

    public function setCompensatorTool(string $compensatorTool): static
    {
        $this->compensatorTool = $compensatorTool;

        return $this;
    }

    public function getCompensatorPayload(): array
    {
        return $this->compensatorPayload;
    }

    public function setCompensatorPayload(array $compensatorPayload): static
    {
        $this->compensatorPayload = $compensatorPayload;

        return $this;
    }

    public function getMetadata(): array
    {
        return $this->metadata;
    }

    public function setMetadata(array $metadata): static
    {
        $this->metadata = $metadata;

        return $this;
    }

    public function getCompensationStatus(): string
    {
        return $this->compensationStatus;
    }

    public function setCompensationStatus(string $compensationStatus): static
    {
        $this->compensationStatus = $compensationStatus;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getCompensatedAt(): ?\DateTimeImmutable
    {
        return $this->compensatedAt;
    }

    public function setCompensatedAt(?\DateTimeImmutable $compensatedAt): static
    {
        $this->compensatedAt = $compensatedAt;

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
