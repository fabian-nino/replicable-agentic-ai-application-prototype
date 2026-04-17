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
    name: "candidate-pool-client",
    version: "1.0.0",
    protocolVersion: "2024-11-05",
    serverCommand: PHP_BINARY . " bin/console masdr3a:operative:run"
)]
final class CandidatePoolMcpClient extends AbstractMcpClient
{
    public function getValidationRules(): ValidationInterface
    {
        return new Validation(
            (new SyntaxRulesCollection())
                ->add(SyntaxRule::expect('getHiringScenario', 'scenarioKey')->toBeString())
                ->add(SyntaxRule::expect('rankCandidatesForJob', 'scenarioKey')->toBeString()),
            (new SemanticRulesCollection())
                ->add(SemanticRule::forArgument('getHiringScenario', 'scenarioKey')->equal('software_developer_2026'))
                ->add(SemanticRule::forArgument('rankCandidatesForJob', 'scenarioKey')->equal('software_developer_2026'))
        );
    }
}
