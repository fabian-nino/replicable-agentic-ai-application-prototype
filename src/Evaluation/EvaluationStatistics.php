<?php declare(strict_types=1);

namespace App\Evaluation;

final class EvaluationStatistics
{
    /** @var array<int, float> */
    private array $logFactorialCache = [
        0 => 0.0,
        1 => 0.0,
    ];

    /**
     * @return array{point: float, lower: float, upper: float, successes: int, total: int}
     */
    public function wilsonInterval(int $successes, int $total, float $z = 1.959963984540054): array
    {
        if ($total <= 0) {
            return [
                'point' => 0.0,
                'lower' => 0.0,
                'upper' => 0.0,
                'successes' => $successes,
                'total' => $total,
            ];
        }

        $phat = $successes / $total;
        $zSquared = $z ** 2;
        $denominator = 1 + ($zSquared / $total);
        $center = ($phat + ($zSquared / (2 * $total))) / $denominator;
        $margin = ($z * sqrt((($phat * (1 - $phat)) + ($zSquared / (4 * $total))) / $total)) / $denominator;

        return [
            'point' => round($phat, 4),
            'lower' => round(max(0.0, $center - $margin), 4),
            'upper' => round(min(1.0, $center + $margin), 4),
            'successes' => $successes,
            'total' => $total,
        ];
    }

    /**
     * @return array{p_value: float, table: array<string, int>}
     */
    public function fisherExact(int $successA, int $failureA, int $successB, int $failureB): array
    {
        $rowOneTotal = $successA + $failureA;
        $rowTwoTotal = $successB + $failureB;
        $columnSuccessTotal = $successA + $successB;
        $columnFailureTotal = $failureA + $failureB;
        $grandTotal = $rowOneTotal + $rowTwoTotal;

        if ($grandTotal === 0) {
            return [
                'p_value' => 1.0,
                'table' => [
                    'success_a' => $successA,
                    'failure_a' => $failureA,
                    'success_b' => $successB,
                    'failure_b' => $failureB,
                ],
            ];
        }

        $observedProbability = $this->hypergeometricProbability(
            $successA,
            $rowOneTotal,
            $rowTwoTotal,
            $columnSuccessTotal,
            $grandTotal
        );

        $min = max(0, $columnSuccessTotal - $rowTwoTotal);
        $max = min($rowOneTotal, $columnSuccessTotal);
        $pValue = 0.0;

        for ($candidateSuccessA = $min; $candidateSuccessA <= $max; $candidateSuccessA++) {
            $probability = $this->hypergeometricProbability(
                $candidateSuccessA,
                $rowOneTotal,
                $rowTwoTotal,
                $columnSuccessTotal,
                $grandTotal
            );

            if ($probability <= $observedProbability + 1e-12) {
                $pValue += $probability;
            }
        }

        return [
            'p_value' => round(min(1.0, $pValue), 6),
            'table' => [
                'success_a' => $successA,
                'failure_a' => $failureA,
                'success_b' => $successB,
                'failure_b' => $failureB,
                'column_failure_total' => $columnFailureTotal,
            ],
        ];
    }

    public function absoluteRiskDifference(int $successA, int $totalA, int $successB, int $totalB): float
    {
        $rateA = $totalA > 0 ? $successA / $totalA : 0.0;
        $rateB = $totalB > 0 ? $successB / $totalB : 0.0;

        return round($rateA - $rateB, 4);
    }

    private function hypergeometricProbability(
        int $successA,
        int $rowOneTotal,
        int $rowTwoTotal,
        int $columnSuccessTotal,
        int $grandTotal
    ): float {
        $successB = $columnSuccessTotal - $successA;
        $failureA = $rowOneTotal - $successA;
        $failureB = $rowTwoTotal - $successB;

        if ($successB < 0 || $failureA < 0 || $failureB < 0) {
            return 0.0;
        }

        $logProbability =
            $this->logCombination($rowOneTotal, $successA) +
            $this->logCombination($rowTwoTotal, $successB) -
            $this->logCombination($grandTotal, $columnSuccessTotal);

        return exp($logProbability);
    }

    private function logCombination(int $n, int $k): float
    {
        if ($k < 0 || $k > $n) {
            return -INF;
        }

        return $this->logFactorial($n) - $this->logFactorial($k) - $this->logFactorial($n - $k);
    }

    private function logFactorial(int $n): float
    {
        if ($n < 2) {
            return 0.0;
        }

        if (isset($this->logFactorialCache[$n])) {
            return $this->logFactorialCache[$n];
        }

        $maxComputed = max(array_keys($this->logFactorialCache));
        $accumulator = $this->logFactorialCache[$maxComputed];

        for ($index = $maxComputed + 1; $index <= $n; $index++) {
            $accumulator += log((float) $index);
            $this->logFactorialCache[$index] = $accumulator;
        }

        return $this->logFactorialCache[$n];
    }
}
