<?php declare(strict_types=1);

namespace App\Tests\Evaluation;

use App\Evaluation\EvaluationStatistics;
use PHPUnit\Framework\TestCase;

final class EvaluationStatisticsTest extends TestCase
{
    public function testFisherExactReturnsStableProbabilityWithoutLgamma(): void
    {
        $statistics = new EvaluationStatistics();

        $result = $statistics->fisherExact(
            successA: 7,
            failureA: 1,
            successB: 1,
            failureB: 7,
        );

        $this->assertArrayHasKey('p_value', $result);
        $this->assertGreaterThan(0.0, $result['p_value']);
        $this->assertLessThanOrEqual(1.0, $result['p_value']);
        $this->assertSame(7, $result['table']['success_a']);
        $this->assertSame(7, $result['table']['failure_b']);
    }
}
