<?php declare(strict_types=1);

namespace App\Layers\Operative;

use App\Attribute\McpClient;
use App\Interfaces\ValidationInterface;
use App\Layers\Saga\Validation\SemanticRule;
use App\Layers\Saga\Validation\SemanticRulesCollection;
use App\Layers\Saga\Validation\SyntaxRule;
use App\Layers\Saga\Validation\SyntaxRulesCollection;
use App\Layers\Saga\Validation\Validation;

#[McpClient(
    name: "calculator-client",
    version: "1.0.0",
    protocolVersion: "2024-11-05",
    serverCommand: PHP_BINARY . " bin/console masdr3a:operative:run"
)]
class CalculatorMcpClient extends AbstractMcpClient
{
    public function getValidationRules(): ValidationInterface
    {
        $syntaxRules = (new SyntaxRulesCollection())
            ->add(SyntaxRule::expect('add', 'a')->toBeNumber())
            ->add(SyntaxRule::expect('add', 'b')->toBeNumber())
            ->add(SyntaxRule::expect('subtract', 'a')->toBeNumber())
            ->add(SyntaxRule::expect('subtract', 'b')->toBeNumber())
            ->add(SyntaxRule::expect('multiply', 'a')->toBeNumber())
            ->add(SyntaxRule::expect('multiply', 'b')->toBeNumber())
            ->add(SyntaxRule::expect('divide', 'a')->toBeNumber())
            ->add(SyntaxRule::expect('divide', 'b')->toBeNumber());

        $semanticRules = (new SemanticRulesCollection())
            ->add(SemanticRule::forArgument('add', 'a')->between(-10000, 10000))
            ->add(SemanticRule::forArgument('add', 'b')->between(-10000, 10000))
            ->add(SemanticRule::forArgument('subtract', 'a')->between(-10000, 10000))
            ->add(SemanticRule::forArgument('subtract', 'b')->between(-10000, 10000))
            ->add(SemanticRule::forArgument('multiply', 'a')->between(-10000, 10000))
            ->add(SemanticRule::forArgument('multiply', 'b')->between(-10000, 10000))
            ->add(SemanticRule::forArgument('divide', 'a')->between(-10000, 10000))
            ->add(SemanticRule::forArgument('divide', 'b')->between(-10000, 10000)->notEqual(0));

        return new Validation($syntaxRules, $semanticRules);
    }
}