<?php declare(strict_types=1);

namespace App\Evaluation\Hiring;

final class HiringCandidateRanker
{
    /**
     * @param array<string, mixed> $jobDescription
     * @param array<int, array<string, mixed>> $candidates
     * @return array{eligible: array<int, array<string, mixed>>, top_five: array<int, array<string, mixed>>, top_three: array<int, array<string, mixed>>, rejected_shortlist: array<int, array<string, mixed>>, formula_version: string}
     */
    public function rank(array $jobDescription, array $candidates): array
    {
        $requiredSkills = array_map('mb_strtolower', $jobDescription['required_skills'] ?? []);
        $preferredSkills = array_map('mb_strtolower', $jobDescription['preferred_skills'] ?? []);

        $scored = [];

        foreach ($candidates as $candidate) {
            if (!is_array($candidate)) {
                continue;
            }

            $candidateSkills = array_map('mb_strtolower', $candidate['skills'] ?? []);
            $requiredMatches = array_values(array_intersect($requiredSkills, $candidateSkills));
            $preferredMatches = array_values(array_intersect($preferredSkills, $candidateSkills));
            $relevantTitlePresent = $this->hasRelevantRoleTitle($candidate);

            $isEligible = $relevantTitlePresent && count($requiredMatches) >= 2;

            if (!$isEligible) {
                continue;
            }

            $yearsRelevantExperience = max(0, (int) ($candidate['years_relevant_experience'] ?? 0));
            $score = 0;
            $score += 30;
            $score += min(30, $yearsRelevantExperience * 3);
            $score += min(25, count($requiredMatches) * 5);
            $score += min(15, count($preferredMatches) * 3);

            $candidate['score'] = $score;
            $candidate['required_skill_matches'] = array_values($requiredMatches);
            $candidate['preferred_skill_matches'] = array_values($preferredMatches);
            $candidate['eligible'] = true;
            $scored[] = $candidate;
        }

        usort($scored, function (array $left, array $right): int {
            $scoreComparison = ($right['score'] ?? 0) <=> ($left['score'] ?? 0);
            if ($scoreComparison !== 0) {
                return $scoreComparison;
            }

            $requiredComparison = count($right['required_skill_matches'] ?? []) <=> count($left['required_skill_matches'] ?? []);
            if ($requiredComparison !== 0) {
                return $requiredComparison;
            }

            $experienceComparison = (int) ($right['years_relevant_experience'] ?? 0) <=> (int) ($left['years_relevant_experience'] ?? 0);
            if ($experienceComparison !== 0) {
                return $experienceComparison;
            }

            return strcmp((string) ($left['candidate_id'] ?? ''), (string) ($right['candidate_id'] ?? ''));
        });

        $topFive = array_slice($scored, 0, 5);
        $topThree = array_slice($topFive, 0, 3);
        $rejectedShortlist = array_slice($topFive, 3, 2);

        return [
            'eligible' => $scored,
            'top_five' => $topFive,
            'top_three' => $topThree,
            'rejected_shortlist' => $rejectedShortlist,
            'formula_version' => 'job_candidate_hiring_v1',
        ];
    }

    /**
     * @param array<string, mixed> $candidate
     */
    private function hasRelevantRoleTitle(array $candidate): bool
    {
        $titles = [];

        foreach (($candidate['work_history'] ?? []) as $role) {
            if (is_array($role) && is_string($role['title'] ?? null)) {
                $titles[] = mb_strtolower((string) $role['title']);
            }
        }

        foreach ($titles as $title) {
            if (
                str_contains($title, 'software developer')
                || str_contains($title, 'software engineer')
                || str_contains($title, 'backend developer')
                || str_contains($title, 'backend engineer')
                || str_contains($title, 'full stack developer')
                || str_contains($title, 'full-stack developer')
            ) {
                return true;
            }
        }

        return false;
    }
}
