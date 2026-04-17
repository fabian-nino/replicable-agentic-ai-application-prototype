<?php declare(strict_types=1);

namespace App\Entity;

use App\Repository\GlobalStateRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: GlobalStateRepository::class)]
class GlobalState
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'uuid', unique: true)]
    private ?Uuid $sessionId = null;

    #[ORM\Column]
    private array $executedTasks = [];

    #[ORM\Column]
    private array $pendingTasks = [];

    #[ORM\Column]
    private array $currentArtifacts = [];

    #[ORM\Column]
    private ?bool $isLocked = null;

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

    public function getExecutedTasks(): array
    {
        return $this->executedTasks;
    }

    public function setExecutedTasks(array $executedTasks): static
    {
        $this->executedTasks = $executedTasks;

        return $this;
    }

    public function getPendingTasks(): array
    {
        return $this->pendingTasks;
    }

    public function setPendingTasks(array $pendingTasks): static
    {
        $this->pendingTasks = $pendingTasks;

        return $this;
    }

    public function getCurrentArtifacts(): array
    {
        return $this->currentArtifacts;
    }

    public function setCurrentArtifacts(array $currentArtifacts): static
    {
        $this->currentArtifacts = $currentArtifacts;

        return $this;
    }

    public function getIsLocked(): ?bool
    {
        return $this->isLocked;
    }

    public function setIsLocked(bool $isLocked): static
    {
        $this->isLocked = $isLocked;

        return $this;
    }
}
