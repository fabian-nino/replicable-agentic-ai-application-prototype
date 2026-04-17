<?php declare(strict_types=1);

namespace App\Layers\Agentic\A2a\DataTransferObject;

final readonly class A2aAgentSkill
{
    public function __construct(
        public string $id,
        public string $name,
        public string $description,
        /** @var string[] */
        public array $inputModes = []
    ) {}

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'inputModes' => $this->inputModes,
        ];
    }
}
