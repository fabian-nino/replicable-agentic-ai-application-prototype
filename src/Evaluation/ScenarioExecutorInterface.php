<?php declare(strict_types=1);

namespace App\Evaluation;

use App\Entity\EvaluationExecution;
use App\Entity\EvaluationRun;

interface ScenarioExecutorInterface
{
    /**
     * @param array{endpoint: string, supervisor_model: string, worker_model: string} $runtimeConfig
     */
    public function execute(
        EvaluationRun $run,
        WorkflowDefinition $workflow,
        int $ordinal,
        string $modelSlot,
        array $runtimeConfig,
        int $timeoutSeconds = 180
    ): EvaluationExecution;
}
