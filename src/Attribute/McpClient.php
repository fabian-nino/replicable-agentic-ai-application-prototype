<?php declare(strict_types=1);

namespace App\Attribute;

use Attribute;
use ReflectionAttribute;
use ReflectionClass;

#[Attribute]
class McpClient
{
    public function __construct(
        public string $name,
        public string $version,
        public string $protocolVersion,
        public string $serverCommand,
    )
    {}

    static function name($objectOrClass): string
    {
        $mcpAttributes = (new ReflectionClass($objectOrClass))->getAttributes(McpClient::class, ReflectionAttribute::IS_INSTANCEOF);

        return $mcpAttributes[0]->newInstance()->name;
    }

    static function version($objectOrClass): string
    {
        $mcpAttributes = (new ReflectionClass($objectOrClass))->getAttributes(McpClient::class, ReflectionAttribute::IS_INSTANCEOF);

        return $mcpAttributes[0]->newInstance()->version;
    }

    static function protocolVersion($objectOrClass): string
    {
        $mcpAttributes = (new ReflectionClass($objectOrClass))->getAttributes(McpClient::class, ReflectionAttribute::IS_INSTANCEOF);

        return $mcpAttributes[0]->newInstance()->protocolVersion;
    }

    static function serverCommand($objectOrClass): string
    {
        $mcpAttributes = (new ReflectionClass($objectOrClass))->getAttributes(McpClient::class, ReflectionAttribute::IS_INSTANCEOF);
        return $mcpAttributes[0]->newInstance()->serverCommand;
    }
}