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
    name: "approval-client",
    version: "1.0.0",
    protocolVersion: "2024-11-05",
    serverCommand: PHP_BINARY . " bin/console masdr3a:operative:run"
)]
final class ApprovalMcpClient extends AbstractMcpClient
{
    public function getValidationRules(): ValidationInterface
    {
        return new Validation(
            (new SyntaxRulesCollection())
                ->add(SyntaxRule::expect('requestApproval', 'requestType')->toBeString())
                ->add(SyntaxRule::expect('requestApproval', 'summary')->toBeString()),
            (new SemanticRulesCollection())
                ->add(SemanticRule::forArgument('requestApproval', 'requestType')->equal('invoice_confirmation'))
        );
    }
}
