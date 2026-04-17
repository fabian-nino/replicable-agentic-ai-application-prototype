<?php declare(strict_types=1);

namespace App\Interfaces;

interface ValidationInterface
{
    public function getSyntaxRules(): SyntaxRulesCollectionInterface;
    public function getSemanticRules(): SemanticRulesCollectionInterface;
}