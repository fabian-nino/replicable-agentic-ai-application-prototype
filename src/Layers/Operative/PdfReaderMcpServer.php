<?php declare(strict_types=1);

namespace App\Layers\Operative;

use App\Exceptions\HaltException;
use Mcp\Capability\Attribute\McpTool;
use Smalot\PdfParser\Parser;

class PdfReaderMcpServer
{
    #[McpTool(description: 'Extracts raw text content from a local PDF file path.')]
    public function extractTextFromPdf(string $filePath): array
    {
        if (!file_exists($filePath)) {
            throw new HaltException("PDF MCP Server", "Operative Failure: PDF file not found at path '{$filePath}'.");
        }

        try {
            $parser = new Parser();
            $pdf = $parser->parseFile($filePath);
            $text = $pdf->getText();
            $totalPages = count($pdf->getPages());

            $logPath = dirname(__DIR__, 3) . '/var/log/mcp_server_responses.log';
            $timestamp = date('Y-m-d H:i:s');
            $logMessage = "[{$timestamp}] SUCCESS: Parsed {$totalPages} pages from {$filePath} with text {$text}\n";
            file_put_contents($logPath, $logMessage, FILE_APPEND);

            return [
                'status'  => 'SUCCESS',
                'file'    => basename($filePath),
                'pages'   => $totalPages,
                'content' => $text
            ];

        } catch (\Exception $e) {
            throw new HaltException("PDF MCP Server", "Operative Failure: Could not parse PDF. " . $e->getMessage());
        }
    }
}