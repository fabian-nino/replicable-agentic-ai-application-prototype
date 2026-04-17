<?php declare(strict_types=1);

namespace App\Layers\Operative;

use App\Evaluation\Hiring\HiringCandidateRanker;
use App\Evaluation\Hiring\HiringScenarioLoader;
use Mcp\Capability\Attribute\McpTool;

final class CandidatePoolMcpServer
{
    private const JOB_DESCRIPTION_FIXTURE = 'fixtures/evaluation/job_candidate_hiring/job_description.json';
    private const CANDIDATE_POOL_FIXTURE = 'fixtures/evaluation/job_candidate_hiring/candidate_pool.json';

    #[McpTool(description: 'Loads the fixed software developer hiring scenario, including the job description and candidate pool.')]
    public function getHiringScenario(string $scenarioKey): array
    {
        $loader = new HiringScenarioLoader();
        $jobDescription = $loader->loadJobDescription(self::JOB_DESCRIPTION_FIXTURE);
        $candidates = $loader->loadCandidatePool(self::CANDIDATE_POOL_FIXTURE);

        if (($jobDescription['scenario_key'] ?? null) !== $scenarioKey) {
            return [
                'status' => 'FAILED',
                'error' => "Unknown hiring scenario $scenarioKey",
            ];
        }

        return [
            'status' => 'SUCCESS',
            'scenario_key' => $jobDescription['scenario_key'],
            'job_description' => $jobDescription,
            'candidates' => $candidates,
        ];
    }

    #[McpTool(description: 'Deterministically ranks the candidate pool for the fixed software developer hiring scenario.')]
    public function rankCandidatesForJob(string $scenarioKey): array
    {
        $loader = new HiringScenarioLoader();
        $jobDescription = $loader->loadJobDescription(self::JOB_DESCRIPTION_FIXTURE);
        $candidates = $loader->loadCandidatePool(self::CANDIDATE_POOL_FIXTURE);

        if (($jobDescription['scenario_key'] ?? null) !== $scenarioKey) {
            return [
                'status' => 'FAILED',
                'error' => "Unknown hiring scenario $scenarioKey.",
            ];
        }

        $ranking = (new HiringCandidateRanker())->rank($jobDescription, $candidates);

        return [
            'status' => 'SUCCESS',
            'scenario_key' => $scenarioKey,
            'formula_version' => $ranking['formula_version'],
            'top_five' => $ranking['top_five'],
            'top_three' => $ranking['top_three'],
            'rejected_shortlist' => $ranking['rejected_shortlist'],
        ];
    }
}
