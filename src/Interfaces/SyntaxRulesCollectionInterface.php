<?php declare(strict_types=1);

namespace App\Interfaces;

interface SyntaxRulesCollectionInterface extends \Iterator
{
    public function current(): SyntaxRuleInterface;
    public function key(): mixed;
    public function next(): void;
    public function rewind(): void;
    public function valid(): bool;
}