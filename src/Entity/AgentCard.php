<?php declare(strict_types=1);

namespace App\Entity;

use App\Repository\AgentCardRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: AgentCardRepository::class)]
class AgentCard
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: 'string', unique: true)]
    private ?string $identity = null;

    #[ORM\Column(length: 255)]
    private ?string $serviceEndpoint = null;

    #[ORM\Column]
    private array $skills = [];

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $behaviorTemplate = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentity(): ?string
    {
        return $this->identity;
    }

    public function setIdentity(string $identity): static
    {
        $this->identity = $identity;

        return $this;
    }

    public function getServiceEndpoint(): ?string
    {
        return $this->serviceEndpoint;
    }

    public function setServiceEndpoint(string $serviceEndpoint): static
    {
        $this->serviceEndpoint = $serviceEndpoint;

        return $this;
    }

    public function getSkills(): array
    {
        return $this->skills;
    }

    public function setSkills(array $skills): static
    {
        $this->skills = $skills;

        return $this;
    }

    public function getBehaviorTemplate(): ?string
    {
        return $this->behaviorTemplate;
    }

    public function setBehaviorTemplate(?string $behaviorTemplate): static
    {
        $this->behaviorTemplate = $behaviorTemplate;

        return $this;
    }
}
