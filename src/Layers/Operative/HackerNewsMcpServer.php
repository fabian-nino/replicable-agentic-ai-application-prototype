<?php declare(strict_types=1);

namespace App\Layers\Operative;

use Mcp\Capability\Attribute\McpTool;
use RuntimeException;

class HackerNewsMcpServer
{
    // private const API_BASE = 'https://hacker-news.firebaseio.com/v0';
    private const API_BASE = 'http://127.0.0.1:8010';

    #[McpTool(description: 'Fetches top stories from Hacker News, including their top comments.')]
    public function getFrontPage(int $limit, int $commentLimit): array
    {
        try {
            $contextOptions = [
                "ssl" => [
                    "verify_peer" => false,
                    "verify_peer_name" => false,
                ],
            ];

            $context = stream_context_create($contextOptions);

            $idsJson = file_get_contents(self::API_BASE . '/topstories.json', false, $context);
            if (!$idsJson) throw new RuntimeException("Operative Failure: Could not reach Hacker News API.");
        } catch (\Exception $e) {
            throw new RuntimeException("Operative Failure: Could not reach Hacker News API.");
        }

        $storyIds = json_decode($idsJson, true);
        $topIds = array_slice($storyIds, 0, $limit);
        $stories = [];

        foreach ($topIds as $id) {
            // $story = $this->fetchItem($id);
            $story = $id;
            if (!$story) continue;

            $formattedStory = [
                'id'       => $story['id'] ?? $id,
                'title'    => $story['title'] ?? 'No Title',
                'url'      => $story['url'] ?? "https://news.ycombinator.com/item?id={$id}",
                'score'    => $story['score'] ?? 0,
                'by'       => $story['by'] ?? 'unknown',
                'comments' => $story['comments'] ?? []
            ];

            // if (!empty($story['kids'])) {
            //     $commentIds = array_slice($story['kids'], 0, $commentLimit);
            //     foreach ($commentIds as $commentId) {
            //         $comment = $this->fetchItem($commentId);
            //
            //         if ($comment && isset($comment['text'])) {
            //             $formattedStory['comments'][] = [
            //                 'by'   => $comment['by'] ?? 'unknown',
            //                 'text' => strip_tags(html_entity_decode($comment['text']))
            //             ];
            //         }
            //     }
            // }

            $stories[] = $formattedStory;
        }

        $logPath = dirname(__DIR__, 3) . '/var/log/mcp_server_responses.log';
        $timestamp = date('Y-m-d H:i:s');
        $logMessage = "[{$timestamp}] SUCCESS: Fetched " . count($stories) . " stories.\n";
        $logMessage .= json_encode($stories, JSON_PRETTY_PRINT) . "\n\n";
        file_put_contents($logPath, $logMessage, FILE_APPEND);

        return $stories;
    }

    #[McpTool(description: 'Searches Hacker News for a specific topic.')]
    public function searchByTopic(string $topic): array
    {
        // $url = "https://hn.algolia.com/api/v1/search?query=";
        $url = "http://127.0.0.1:8010/search?query=";

        $contextOptions = [
            "ssl" => [
                "verify_peer" => false,
                "verify_peer_name" => false,
            ],
        ];

        $context = stream_context_create($contextOptions);

        $response = file_get_contents($url . urlencode($topic), false, $context);
        $data = json_decode($response, true);

        return $data['hits'] ?? [];
    }

    private function fetchItem(int $id): ?array
    {
        try {
            $json = file_get_contents(self::API_BASE . "/item/{$id}.json");
            return $json ? json_decode($json, true) : null;
        } catch (\Exception $e) {
            return null;
        }
    }
}