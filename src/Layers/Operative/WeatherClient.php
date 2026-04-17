<?php declare(strict_types=1);

namespace App\Layers\Operative;

use App\Attribute\McpClient;
use App\Interfaces\ValidationInterface;
use App\Layers\Operative\AbstractMcpClient;
use App\Layers\Saga\Validation\SemanticRule;
use App\Layers\Saga\Validation\SemanticRulesCollection;
use App\Layers\Saga\Validation\SyntaxRule;
use App\Layers\Saga\Validation\SyntaxRulesCollection;
use App\Layers\Saga\Validation\Validation;

#[McpClient(
    name: "weather-client",
    version: "1.0.0",
    protocolVersion: "2024-11-05",
    serverCommand: "node '/Users/fabiannino/Documents/School/CSUF/Classes/2026A Spring CPSC 598/Prototype/quickstart-resources/weather-server-typescript/build/index.js'"
)]
class WeatherClient extends AbstractMcpClient
{

    public function getValidationRules(): ValidationInterface
    {
        return new Validation(
            (new SyntaxRulesCollection())
                ->add(SyntaxRule::expect('get-forecast', 'latitude')->toBeNumber())
                ->add(SyntaxRule::expect('get-forecast', 'longitude')->toBeNumber())
            ,
            (new SemanticRulesCollection())
                ->add(SemanticRule::forArgument('get-forecast', 'latitude')->between(-90, 90))
                ->add(SemanticRule::forArgument('get-forecast', 'longitude')->between(-180, 180))
        );
    }
}