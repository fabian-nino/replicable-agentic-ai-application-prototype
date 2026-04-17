<?php declare(strict_types=1);

namespace App\Layers\Executive;

/**
 * Represents a tool for creating a multi-step execution plan (DAG) utilizing available agent personas.
 * Tasks can be executed in parallel or sequentially based on dependencies.
 * https://developers.openai.com/api/docs/guides/function-calling?lang=javascript
 */
class CreatePlanTool
{
    public function __construct(
        private readonly string $name,
        private readonly array $availablePersonas
    )
    {}

    public function getDefinition(): array
    {
        $required = array_column(
            array: (new \ReflectionClass(Task::class))
                ->getProperties(\ReflectionProperty::IS_READONLY),
            column_key: 'name'
        );

        return [
            'type' => 'function',
            'function' => [
                'name' => $this->name,
                'description' => 'Creates a multi-step execution plan (DAG) using available agent personas. Tasks can run in parallel or sequentially based on dependencies.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'tasks' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'step_id' => [
                                        'type' => 'string',
                                        'description' => 'Unique identifier for this stem (ie. step_1)'
                                    ],
                                    'persona' => [
                                        'type' => 'string',
                                        'enum' => $this->availablePersonas
                                    ],
                                    'goal' => [
                                        'type' => 'string',
                                        'description' => 'The specific goal for this step'
                                    ],
                                    'depends_on' => [
                                        'type' => 'array',
                                        'items' => ['type' => 'string'],
                                        'description' => 'Array of step_ids that MUST complete before this step starts. Leave empty for parallel/initial tasks.'
                                    ]
                                ],
                                'required' => $required
                            ]
                        ]
                    ],
                    'required' => ['tasks']
                ]
            ]
        ];
    }
}