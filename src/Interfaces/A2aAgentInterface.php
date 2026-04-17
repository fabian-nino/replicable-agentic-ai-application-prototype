<?php declare(strict_types=1);

namespace App\Interfaces;

use App\Layers\Agentic\A2a\DataTransferObject\A2aAgentCard;

interface A2aAgentInterface
{
    public function getAgentCard(): A2aAgentCard;
}