<?php declare(strict_types=1);

namespace App\Interfaces;

interface ClientInterface
{
    public function connect(): void;
    public function disconnect(): void;
    public function getValidationRules(): ValidationInterface;
    public function setValidationContext(array $context): void;
    public function clearValidationContext(): void;
    public function supportsTool(string $toolName): bool;
    public function getDiscoveredSchemas(): array;
    public function dispatchToolCall(string $toolName, array $arguments): void;
    public function callTool(string $toolName, array $arguments): array;
    public function waitForResponse(): array;
}
