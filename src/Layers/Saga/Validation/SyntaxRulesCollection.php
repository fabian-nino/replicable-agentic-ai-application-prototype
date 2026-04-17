<?php declare(strict_types=1);

namespace App\Layers\Saga\Validation;

use App\Interfaces\SyntaxRuleInterface;
use App\Interfaces\SyntaxRulesCollectionInterface;

class SyntaxRulesCollection implements SyntaxRulesCollectionInterface
{
    private array $rules = [];
    private int $position = 0;

    public function add(SyntaxRuleInterface $rule): self
    {
        $this->rules[] = $rule;
        return $this;
    }

    public function current(): SyntaxRuleInterface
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