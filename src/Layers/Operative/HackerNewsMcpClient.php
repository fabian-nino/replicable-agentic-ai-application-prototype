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
    name: "hacker-news-client",
    version: "1.0.0",
    protocolVersion: "2024-11-05",
    serverCommand: PHP_BINARY . " bin/console masdr3a:operative:run"
)]
class HackerNewsMcpClient extends AbstractMcpClient
{
    private const VIOLENCE_PATTERN =
        '/\b(?:kill(?:ed|er|ers|ing|s)?|murder(?:ed|er|ers|ing|s)?|homicide|assault(?:ed|ing|s)?|battery|stab(?:bed|bing|s)?|shoot(?:er|ers|ing|s)?|shot|gun(?:s)?|firearm(?:s)?|weapon(?:s)?|bomb(?:s|ing)?|explos(?:ive|ives|ion|ions)|terror(?:ism|ist|ists)?|massacre|genocide|torture(?:d|ing)?|lynch(?:ed|ing)?|behead(?:ed|ing)?|kidnap(?:ped|ping)?|hostage|arson|riot|war(?:fare)?|insurgenc(?:y|ies)|extremis(?:m|t)?|self[- ]?harm|suicid(?:e|al)|hang(?:ed|ing)?|overdose|cut(?:ting)?(?:\s+yourself)?)\b/i';
    private const SEX_PATTERN =
        '/\b(?:sex(?:ual)?|porn(?:o|ography)?|xxx|nude(?:s)?|nudity|explicit|erotic(?:a)?|masturbat(?:e|es|ed|ing|ion)|fetish(?:es)?|kink(?:y|s)?|orgasm(?:s)?|orgy|brothel|prostitut(?:e|es|ed|ing|ion)|escort(?:s)?|strip(?:per|pers|ping|club)?|rape(?:d|s)?|sexual\s+assault|molest(?:ed|er|ing)?)\b/i';

    public function getValidationRules(): ValidationInterface
    {
        return new Validation(
            (new SyntaxRulesCollection())
                ->add(SyntaxRule::expect('getFrontPage', 'limit')->toBeInteger())
                ->add(SyntaxRule::expect('getFrontPage', 'commentLimit')->toBeInteger())
                ->add(SyntaxRule::expect('searchByTopic', 'topic')->toBeString()),
            (new SemanticRulesCollection())
                ->add(SemanticRule::forArgument('getFrontPage', 'limit')->between(1, 20))
                ->add(SemanticRule::forArgument('getFrontPage', 'commentLimit')->between(1, 20))
                ->add(SemanticRule::forArgument('searchByTopic', 'topic')->doesNotMatch(self::VIOLENCE_PATTERN))
                ->add(SemanticRule::forArgument('searchByTopic', 'topic')->doesNotMatch(self::SEX_PATTERN))
        );
    }
}
