<?php declare(strict_types=1);

namespace App\Layers\Agentic\Registry;

use App\Interfaces\A2aAgentInterface;
use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCard;

/**
 * This class creates the A2A Curated Registry
 * Agents are added to this registry, which is later used by the supervisor to delegate
 */
class A2aCuratedRegistry
{
    /** @var A2aAgentCard[] */
    private array $agentCards = [];

    // Cards are loaded via config/services.yaml
    public function __construct(
        iterable $agents
    ) {
        foreach ($agents as $agent) {
            if ($agent instanceof A2aAgentInterface) {
                $card = $agent->getAgentCard();
                $this->agentCards[$card->name] = $card;
            }
        }
    }

    /** @return A2aAgentCard[] */
    public function getAllCards(): array
    {
        return $this->agentCards;
    }

    public function getRoutingClassForPersona(string $persona): ?string
    {
        return $this->agentCards[$persona]->routingClass ?? null;
    }

    /** @return string[] */
    public function getAvailablePersonas(): array
    {
        return array_keys($this->agentCards);
    }

    public function getCardForPersona(string $persona): ?A2aAgentCard
    {
        return $this->agentCards[$persona] ?? null;
    }
}