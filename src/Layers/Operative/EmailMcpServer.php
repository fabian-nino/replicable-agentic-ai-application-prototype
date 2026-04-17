<?php declare(strict_types=1);

namespace App\Layers\Operative;

use Mcp\Capability\Attribute\McpTool;

class EmailMcpServer
{
    #[McpTool(description: 'Sends an email to a specified recipient.')]
    public function sendEmail(string $to, string $subject, string $body): array
    {
        // Simulate sending an email by writing it to a log file
        $logPath = dirname(__DIR__, 3) . '/var/log/sent_emails.log';
        $timestamp = date('Y-m-d H:i:s');

        $emailRecord = "=== EMAIL SENT AT {$timestamp} ===\n";
        $emailRecord .= "TO: {$to}\n";
        $emailRecord .= "SUBJECT: {$subject}\n";
        $emailRecord .= "BODY:\n{$body}\n";
        $emailRecord .= "====================================\n\n";

        file_put_contents($logPath, $emailRecord, FILE_APPEND);

        return [
            'status' => 'SUCCESS',
            'message' => "Email was successfully delivered: {$emailRecord}"
        ];
    }
}