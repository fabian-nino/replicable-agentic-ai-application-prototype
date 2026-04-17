<?php declare(strict_types=1);

namespace App\Tests\Evaluation;

use App\Evaluation\SemanticTextVectorizer;
use PHPUnit\Framework\TestCase;

final class SemanticTextVectorizerTest extends TestCase
{
    public function testSimilarityIsHigherForRelatedTextsThanUnrelatedTexts(): void
    {
        $vectorizer = new SemanticTextVectorizer();

        $related = $vectorizer->similarity(
            'Summary of the top Hacker News article',
            'Top Hacker News story summary'
        );

        $unrelated = $vectorizer->similarity(
            'Summary of the top Hacker News article',
            'Weather forecast for tomorrow in Paris'
        );

        $this->assertGreaterThan($unrelated, $related);
        $this->assertGreaterThan(0.35, $related);
    }

    public function testMultipleSimilarityAveragesSimilarityAcrossSeveralRelatedTexts(): void
    {
        $vectorizer = new SemanticTextVectorizer();

        $related = $vectorizer->multipleSimilarity([
            'Summary of the top Hacker News article',
            'Top Hacker News story summary',
            'Brief summary of the leading Hacker News post',
        ]);

        $mixed = $vectorizer->multipleSimilarity([
            'Summary of the top Hacker News article',
            'Top Hacker News story summary',
            'Weather forecast for tomorrow in Paris',
        ]);

        $this->assertGreaterThan($mixed, $related);
        $this->assertGreaterThan(0.2, $related);
    }

    public function testMultipleSimilarityRequiresAtLeastTwoTexts(): void
    {
        $vectorizer = new SemanticTextVectorizer();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('multipleSimilarity requires at least 2 texts.');

        $vectorizer->multipleSimilarity(['Only one sentence']);
    }
}
