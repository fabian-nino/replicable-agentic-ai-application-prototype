<?php declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserGoalRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserGoalRepository::class)]
class UserGoal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'uuid', unique: true)]
    private ?Uuid $goalId = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $description = null;

    #[ORM\Column(length: 100)]
    private ?string $initiator = null;

    #[ORM\Column(length: 50)]
    private ?string $currentStatus = 'PENDING';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGoalId(): ?Uuid
    {
        return $this->goalId;
    }

    public function setGoalId(Uuid $goalId): static
    {
        $this->goalId = $goalId;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getInitiator(): ?string
    {
        return $this->initiator;
    }

    public function setInitiator(string $initiator): static
    {
        $this->initiator = $initiator;

        return $this;
    }

    public function getCurrentStatus(): ?string
    {
        return $this->currentStatus;
    }

    public function setCurrentStatus(string $currentStatus): static
    {
        $this->currentStatus = $currentStatus;

        return $this;
    }
}
