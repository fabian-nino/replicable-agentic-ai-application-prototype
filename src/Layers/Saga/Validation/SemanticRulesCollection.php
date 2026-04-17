<?php declare(strict_types=1);

namespace App\Layers\Saga\Validation;

use App\Interfaces\SemanticRuleInterface;
use App\Interfaces\SemanticRulesCollectionInterface;

class SemanticRulesCollection implements SemanticRulesCollectionInterface
{
    private array $rules = [];
    private int $position = 0;

    public function add(SemanticRuleInterface $rule): self
    {
        $this->rules[] = $rule;
        return $this;
    }

    public function current(): SemanticRuleInterface
    {
        return $this->rules[$this->position];
    }

    public function key(): mixed
    {
        return $this->position;
    }

    public function next(): void
    {
        ++$this->position;
    }

    public function rewind(): void
    {
        $this->position = 0;
    }

    public function valid(): bool
    {
        return isset($this->rules[$this->position]);
    }
}