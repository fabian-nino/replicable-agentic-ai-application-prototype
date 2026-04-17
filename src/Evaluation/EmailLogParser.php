<?php declare(strict_types=1);

namespace App\Evaluation;

final class EmailLogParser
{
    /**
     * @return list<array{timestamp: string|null, to: string, subject: string, body: string, raw: string, body_lines: list<string>, fingerprint: string}>
     */
    public function parse(string $logContents): array
    {
        if (trim($logContents) === '') {
            return [];
        }

        $blocks = preg_split('/(?=^=== EMAIL SENT AT)/m', trim($logContents)) ?: [];
        $emails = [];

        foreach ($blocks as $block) {
            $raw = trim($block);
            if ($raw === '') {
                continue;
            }

            $timestamp = null;
            if (preg_match('/^=== EMAIL SENT AT (.+?) ===$/m', $raw, $matches) === 1) {
                $timestamp = trim($matches[1]);
            }

            $to = '';
            if (preg_match('/^TO:\s*(.+)$/mi', $raw, $matches) === 1) {
                $to = trim($matches[1]);
            }

            $subject = '';
            if (preg_match('/^SUBJECT:\s*(.+)$/mi', $raw, $matches) === 1) {
                $subject = trim($matches[1]);
            }

            $body = '';
            if (preg_match('/^BODY:\n(.*?)(?:\n=+|\z)/ms', $raw, $matches) === 1) {
                $body = trim($matches[1]);
            }

            $bodyLines = array_values(array_filter(
                array_map('trim', preg_split('/\R/', $body) ?: []),
                static fn (string $line): bool => $line !== ''
            ));

            $emails[] = [
                'timestamp' => $timestamp,
                'to' => $to,
                'subject' => $subject,
                'body' => $body,
                'raw' => $raw,
                'body_lines' => $bodyLines,
                'fingerprint' => hash('sha256', $to . "\n" . $subject . "\n" . $body),
            ];
        }

        return $emails;
    }
}
