<?php declare(strict_types=1);

namespace App\Entity;

use App\Layers\Saga\SagaLogEventLabels;
use App\Repository\ShadowLogEntryRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ShadowLogEntryRepository::class)]
class ShadowLogEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'uuid', unique: true)]
    private ?Uuid $entryId = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $timestamp = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $promptPayload = null;

    #[ORM\Column]
    private array $toolCallJson = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $ragContext = null;

    #[ORM\Column(length: 255)]
    private ?string $transition = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $message = null;

    #[ORM\Column(enumType: SagaLogEventLabels::class)]
    private ?SagaLogEventLabels $sagaEvent = null;

    public function __construct()
    {
        $this->timestamp = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntryId(): ?Uuid
    {
        return $this->entryId;
    }

    public function setEntryId(Uuid $entryId): static
    {
        $this->entryId = $entryId;

        return $this;
    }

    public function getTimestamp(): ?\DateTimeImmutable
    {
        return $this->timestamp;
    }

    public function setTimestamp(\DateTimeImmutable $timestamp): static
    {
        $this->timestamp = $timestamp;

        return $this;
    }

    public function getPromptPayload(): ?string
    {
        return $this->promptPayload;
    }

    public function setPromptPayload(string $promptPayload): static
    {
        $this->promptPayload = $promptPayload;

        return $this;
    }

    public function getToolCallJson(): array
    {
        return $this->toolCallJson;
    }

    public function setToolCallJson(array $toolCallJson): static
    {
        $this->toolCallJson = $toolCallJson;

        return $this;
    }

    public function getRagContext(): ?string
    {
        return $this->ragContext;
    }

    public function setRagContext(?string $ragContext): static
    {
        $this->ragContext = $ragContext;

        return $this;
    }

    public function getTransition(): ?string
    {
        return $this->transition;
    }

    public function setTransition(string $transition): static
    {
        $this->transition = mb_substr($transition, 0, 255);

        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getSagaEvent(): ?SagaLogEventLabels
    {
        return $this->sagaEvent;
    }

    public function setSagaEvent(SagaLogEventLabels $sagaEvent): static
    {
        $this->sagaEvent = $sagaEvent;

        return $this;
    }
}
