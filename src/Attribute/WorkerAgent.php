<?php declare(strict_types=1);

namespace App\Attribute;

use Attribute;
use ReflectionAttribute;
use ReflectionClass;

#[Attribute]
class WorkerAgent
{
    public function __construct(
        public string $instruction,
    )
    {}

    static function instruction($objectOrClass): string
    {
        $attributes = (new ReflectionClass($objectOrClass))->getAttributes(WorkerAgent::class, ReflectionAttribute::IS_INSTANCEOF);

        return $attributes[0]->newInstance()->instruction;
    }

}