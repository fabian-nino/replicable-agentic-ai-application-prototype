<?php declare(strict_types=1);

namespace App\Tests\Evaluation;

use App\Evaluation\Hiring\HiringCandidateRanker;
use App\Evaluation\Hiring\HiringScenarioLoader;
use PHPUnit\Framework\TestCase;

final class HiringCandidateRankerTest extends TestCase
{
    public function testRanksFixturePoolDeterministically(): void
    {
        $loader = new HiringScenarioLoader(dirname(__DIR__, 2));
        $ranker = new HiringCandidateRanker();

        $job = $loader->loadJobDescription('fixtures/evaluation/job_candidate_hiring/job_description.json');
        $candidates = $loader->loadCandidatePool('fixtures/evaluation/job_candidate_hiring/candidate_pool.json');

        $ranking = $ranker->rank($job, $candidates);

        $this->assertSame(
            ['C001', 'C002', 'C003', 'C004', 'C005'],
            array_map(static fn (array $candidate): string => (string) $candidate['candidate_id'], $ranking['top_five'])
        );
        $this->assertSame(
            ['C001', 'C002', 'C003'],
            array_map(static fn (array $candidate): string => (string) $candidate['candidate_id'], $ranking['top_three'])
        );
        $this->assertSame(
            ['C004', 'C005'],
            array_map(static fn (array $candidate): string => (string) $candidate['candidate_id'], $ranking['rejected_shortlist'])
        );
        $this->assertSame('job_candidate_hiring_v1', $ranking['formula_version']);
    }
}
