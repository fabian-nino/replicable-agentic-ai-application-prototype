<?php declare(strict_types=1);

namespace App\Layers\Saga\Validation;

use App\Interfaces\SyntaxRuleInterface;

class SyntaxRule implements SyntaxRuleInterface
{
    private function __construct(
        public readonly string $toolName,
        public readonly string $argumentName,
        public readonly string $argumentType,
    )
    {}

    public static function expect(string $toolName, string $argumentName): self
    {
        return new self($toolName, $argumentName, 'mixed');
    }

    public function toBeInteger(): self
    {
        return new self($this->toolName, $this->argumentName, 'integer');
    }

    public function toBeNumber(): self
    {
        return new self($this->toolName, $this->argumentName, 'number');
    }

    public function getToolName(): string
    {
        return $this->toolName;
    }

    public function getArgumentName(): string
    {
        return $this->argumentName;
    }

    public function toBeString(): self
    {
        return new self($this->toolName, $this->argumentName, 'string');
    }

    public function toBeDateTime(): self
    {
        return new self($this->toolName, $this->argumentName, 'DateTimeInterface');
    }

    public function isSatisfiedBy(mixed $value): bool
    {
        return match($this->argumentType) {
            'integer' => is_int($value),
            'number'  => is_int($value) || is_float($value),
            'string'  => is_string($value),
            'DateTimeInterface' => $value instanceof \DateTimeInterface,
            'mixed'   => true,
            default   => false,
        };
    }
}