<?php declare(strict_types=1);

namespace App\Layers\Saga\Validation;

use App\Interfaces\SemanticRulesCollectionInterface;
use App\Interfaces\SyntaxRulesCollectionInterface;
use App\Interfaces\ValidationInterface;

class Validation implements ValidationInterface
{
    public function __construct(
        private readonly SyntaxRulesCollectionInterface $syntaxRules,
        private readonly SemanticRulesCollectionInterface $semanticRules
    ) {}

    public function getSyntaxRules(): SyntaxRulesCollectionInterface
    {
        return $this->syntaxRules;
    }

    public function getSemanticRules(): SemanticRulesCollectionInterface
    {
        return $this->semanticRules;
    }
}