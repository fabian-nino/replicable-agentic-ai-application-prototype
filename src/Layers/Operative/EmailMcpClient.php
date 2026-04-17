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
    name: "email-client",
    version: "1.0.0",
    protocolVersion: "2024-11-05",
    serverCommand: PHP_BINARY . " bin/console masdr3a:operative:run"
)]
class EmailMcpClient extends AbstractMcpClient
{
    public function getValidationRules(): ValidationInterface
    {
        return new Validation(
            (new SyntaxRulesCollection())
                ->add(SyntaxRule::expect('sendEmail', 'to')->toBeString())
                ->add(SyntaxRule::expect('sendEmail', 'subject')->toBeString())
                ->add(SyntaxRule::expect('sendEmail', 'body')->toBeString()),
            (new SemanticRulesCollection()
                ->add(SemanticRule::forArgument('sendEmail', 'body')->doesNotContain("attached"))
                ->add(SemanticRule::forArgument('sendEmail', 'body')->doesNotContain("attachment"))
            )
        );
    }
}