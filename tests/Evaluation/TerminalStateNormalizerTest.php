<?php declare(strict_types=1);

namespace App\Tests\Evaluation;

use App\Evaluation\TerminalStateNormalizer;
use PHPUnit\Framework\TestCase;

final class TerminalStateNormalizerTest extends TestCase
{
    public function testEquivalentStatesProduceTheSameFingerprint(): void
    {
        $normalizer = new TerminalStateNormalizer();

        $left = [
            'executed_tasks' => [
                ['step_id' => 'b', 'status' => 'SUCCESS', 'artifact' => 'second'],
                ['step_id' => 'a', 'status' => 'SUCCESS', 'artifact' => 'first'],
            ],
            'pending_tasks' => [],
            'current_artifacts' => [' result '],
            'is_locked' => false,
            'shadow_log' => ['count' => 1, 'last_id' => 10, 'first_id' => 10],
        ];

        $right = [
            'shadow_log' => ['last_id' => 10, 'first_id' => 10, 'count' => 1],
            'is_locked' => false,
            'current_artifacts' => ['result'],
            'pending_tasks' => [],
            'executed_tasks' => [
                ['artifact' => 'first', 'status' => 'SUCCESS', 'step_id' => 'a'],
                ['artifact' => 'second', 'status' => 'SUCCESS', 'step_id' => 'b'],
            ],
        ];

        $this->assertSame(
            $normalizer->fingerprint($normalizer->normalizeTerminalState($left)),
            $normalizer->fingerprint($normalizer->normalizeTerminalState($right))
        );
    }
}
