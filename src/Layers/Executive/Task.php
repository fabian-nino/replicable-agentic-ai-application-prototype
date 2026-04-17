<?php declare(strict_types=1);

namespace App\Layers\Executive;

class Task
{
    public function __construct(
        readonly public string $step_id,
        readonly public string $persona,
        readonly public string $goal,
        readonly public array  $depends_on,
        public ?TaskStatus     $status = null,
        public ?string         $artifact = null
    )
    {
    }

    static public function fromArray(array $data): self
    {
        return new self(
            $data['step_id'],
            $data['persona'],
            $data['goal'],
            $data['depends_on'],
            TaskStatus::tryFrom($data['status']),
            $data['artifact']
        );
    }

    public function toArray(): array
    {
        return [
            'step_id' => $this->step_id,
            'persona' => $this->persona,
            'goal' => $this->goal,
            'depends_on' => $this->depends_on,
            'status' => $this->status->value,
            'artifact' => $this->artifact,
        ];
    }

    public function header(): array
    {
        return [
            'step_id' => $this->step_id,
            'persona' => $this->persona,
            'goal' => $this->goal,
            'depends_on' => $this->depends_on,
        ];
    }
}