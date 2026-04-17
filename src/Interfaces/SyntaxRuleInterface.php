<?php declare(strict_types=1);

namespace App\Interfaces;

interface SyntaxRuleInterface
{
    public function getToolName(): string;
    public function getArgumentName(): string;
    public function isSatisfiedBy(mixed $value): bool;
}