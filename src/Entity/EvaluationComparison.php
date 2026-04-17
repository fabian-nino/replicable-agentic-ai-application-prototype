<?php declare(strict_types=1);

namespace App\Entity;

use App\Repository\EvaluationComparisonRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EvaluationComparisonRepository::class)]
class EvaluationComparison
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?EvaluationRun $evaluationRun = null;

    #[ORM\Column(length: 50)]
    private string $comparisonType = '';

    #[ORM\Column]
    private array $comparedExecutions = [];

    #[ORM\Column(length: 100)]
    private string $metricName = '';

    #[ORM\Column(length: 50)]
    private string $metricValue = '';

    #[ORM\Column]
    private array $details = [];

    public function getId(): ?int
    {
        return $this->id;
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

    public function getComparisonType(): string
    {
        return $this->comparisonType;
    }

    public function setComparisonType(string $comparisonType): static
    {
        $this->comparisonType = $comparisonType;

        return $this;
    }

    public function getComparedExecutions(): array
    {
        return $this->comparedExecutions;
    }

    public function setComparedExecutions(array $comparedExecutions): static
    {
        $this->comparedExecutions = $comparedExecutions;

        return $this;
    }

    public function getMetricName(): string
    {
        return $this->metricName;
    }

    public function setMetricName(string $metricName): static
    {
        $this->metricName = $metricName;

        return $this;
    }

    public function getMetricValue(): string
    {
        return $this->metricValue;
    }

    public function setMetricValue(string $metricValue): static
    {
        $this->metricValue = $metricValue;

        return $this;
    }

    public function getDetails(): array
    {
        return $this->details;
    }

    public function setDetails(array $details): static
    {
        $this->details = $details;

        return $this;
    }
}
