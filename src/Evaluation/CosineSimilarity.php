<?php declare(strict_types=1);

namespace App\Evaluation;

class CosineSimilarity
{
    public static function similarity(array $a, array $b): float
    {
        $dot = 0.0;
        $magA = 0.0;
        $magB = 0.0;

        $length = max(count($a), count($b));

        for ($i = 0; $i < $length; $i++) {
            $va = $a[$i] ?? 0.0;
            $vb = $b[$i] ?? 0.0;

            $dot += $va * $vb;
            $magA += $va * $va;
            $magB += $vb * $vb;
        }

        if ($magA == 0.0 || $magB == 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($magA) * sqrt($magB));
    }
}