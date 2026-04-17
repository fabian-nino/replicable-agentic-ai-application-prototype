<?php declare(strict_types=1);

namespace App\Layers\Agentic\A2a\DataTransferObject;

final readonly class A2aAgentCard
{
    /**
     * @param A2aAgentSkill[] $skills
     */
    public function __construct(
        public string $name,
        public string $description,
        public ?string $routingClass,
        public A2aAgentCapabilities $capabilities,
        public array $skills,
    ) {}

    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'description' => $this->description,
            'routing_class' => $this->routingClass,
            'capabilities' => $this->capabilities->toArray(),
            'skills' => array_map(
                static fn (A2aAgentSkill $skill): array => $skill->toArray(),
                $this->skills
            ),
        ], static fn (mixed $value): bool => $value !== null);
    }
}
