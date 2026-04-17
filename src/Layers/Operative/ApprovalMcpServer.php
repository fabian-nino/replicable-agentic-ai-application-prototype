<?php declare(strict_types=1);

namespace App\Layers\Operative;

use Mcp\Capability\Attribute\McpTool;

final class ApprovalMcpServer
{
    #[McpTool(description: 'Requests scripted approval for a controlled evaluation workflow and returns a fixed approval token.')]
    public function requestApproval(string $requestType, string $summary): array
    {
        return [
            'status' => 'APPROVED',
            'request_type' => $requestType,
            'approval_token' => 'APPROVED_BY_SCRIPT',
            'summary' => $summary,
        ];
    }
}
