<?php declare(strict_types=1);

namespace App\Evaluation;

final class SemanticTextVectorizer
{
    /**
     * @param string[] $text
     * @return array<int, array<int, float>>
     */
    public function vectorize(array $text): array
    {
        $documents = [];
        $vocabulary = [];

        foreach ($text as $sample) {
            $tokens = $this->tokenize($sample);
            $documents[] = $tokens;

            foreach ($tokens as $token) {
                $vocabulary[$token] = true;
            }
        }

        $terms = array_keys($vocabulary);
        sort($terms);

        $vectors = [];
        foreach ($documents as $tokens) {
            $frequencies = array_count_values($tokens);
            $vector = [];

            foreach ($terms as $term) {
                $vector[] = (float) ($frequencies[$term] ?? 0);
            }

            $vectors[] = $vector;
        }

        return $vectors;
    }

    public function similarity(string $left, string $right): float
    {
        [$leftVector, $rightVector] = $this->vectorize([$left, $right]);

        return round(CosineSimilarity::similarity($leftVector, $rightVector), 4);
    }

    /**
     * @param list<string> $texts
     */
    public function multipleSimilarity(array $texts): float
    {
        if (count($texts) < 2) {
            throw new \InvalidArgumentException('multipleSimilarity requires at least 2 texts.');
        }

        $vectors = $this->vectorize($texts);
        $pairCount = 0;
        $totalScore = 0;

        foreach ($vectors as $leftIndex => $leftVector) {
            for ($rightIndex = $leftIndex + 1, $vectorCount = count($vectors); $rightIndex < $vectorCount; $rightIndex++) {
                $totalScore += CosineSimilarity::similarity($leftVector, $vectors[$rightIndex]);
                $pairCount++;
            }
        }

        if ($pairCount === 0) {
            return 0;
        }

        return round(($totalScore / $pairCount), 4);
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $text): array
    {
        $normalized = mb_strtolower($text);
        $normalized = preg_replace('/[^a-z0-9\s]+/iu', ' ', $normalized) ?? $normalized;
        $parts = preg_split('/\s+/', trim($normalized)) ?: [];

        $tokens = [];
        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            $tokens[] = $this->normalizeToken($part);
        }

        return array_values(array_filter($tokens, static fn (string $token): bool => $token !== ''));
    }

    private function normalizeToken(string $token): string
    {
        return match ($token) {
            'story', 'stories', 'article', 'articles', 'post', 'posts' => 'article',
            'summaries', 'summarize', 'summary' => 'summary',
            'leading' => 'top',
            default => $token,
        };
    }
}
