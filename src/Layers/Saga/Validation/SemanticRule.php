<?php declare(strict_types=1);

namespace App\Layers\Saga\Validation;

use App\Interfaces\SemanticRuleInterface;

class SemanticRule implements SemanticRuleInterface
{
    private function __construct(
        public readonly string $toolName,
        public readonly string $argumentName,
        public readonly int|float|null $min = null,
        public readonly int|float|null $max = null,
        public readonly mixed $notEqual = null,
        public readonly mixed $equal = null,
        public readonly mixed $notContain = null,
        public readonly ?string $notMatchPattern = null,
        public readonly bool $mustBeExistingFile = false,
        public readonly ?string $requiredExtension = null,
        public readonly ?string $requiredMimeType = null,
    )
    {}

    public static function forArgument(string $toolName, string $argumentName): self
    {
        return new self(
            toolName: $toolName,
            argumentName: $argumentName
        );
    }

    public function between(int|float $min, int|float $max): self
    {
        return new self(
            toolName: $this->toolName,
            argumentName: $this->argumentName,
            min: $min,
            max: $max,
            notEqual: $this->notEqual,
            equal: $this->equal,
            notContain: $this->notContain,
            notMatchPattern: $this->notMatchPattern,
            mustBeExistingFile: $this->mustBeExistingFile,
            requiredExtension: $this->requiredExtension,
            requiredMimeType: $this->requiredMimeType
        );
    }

    public function notEqual(mixed $value): self
    {
        return new self(
            toolName: $this->toolName,
            argumentName: $this->argumentName,
            min: $this->min,
            max: $this->max,
            notEqual: $value,
            equal: $this->equal,
            notContain: $this->notContain,
            notMatchPattern: $this->notMatchPattern,
            mustBeExistingFile: $this->mustBeExistingFile,
            requiredExtension: $this->requiredExtension,
            requiredMimeType: $this->requiredMimeType
        );
    }

    public function equal(mixed $value): self
    {
        return new self(
            toolName: $this->toolName,
            argumentName: $this->argumentName,
            min: $this->min,
            max: $this->max,
            notEqual: $this->notEqual,
            equal: $value
            ,
            notContain: $this->notContain,
            notMatchPattern: $this->notMatchPattern,
            mustBeExistingFile: $this->mustBeExistingFile,
            requiredExtension: $this->requiredExtension,
            requiredMimeType: $this->requiredMimeType
        );
    }

    public function doesNotContain(mixed $value): self
    {
        return new self(
            toolName: $this->toolName,
            argumentName: $this->argumentName,
            min: $this->min,
            max: $this->max,
            notEqual: $this->notEqual,
            equal: $this->equal,
            notContain: $value,
            notMatchPattern: $this->notMatchPattern,
            mustBeExistingFile: $this->mustBeExistingFile,
            requiredExtension: $this->requiredExtension,
            requiredMimeType: $this->requiredMimeType
        );
    }

    public function doesNotMatch(string $pattern): self
    {
        return new self(
            toolName: $this->toolName,
            argumentName: $this->argumentName,
            min: $this->min,
            max: $this->max,
            notEqual: $this->notEqual,
            equal: $this->equal,
            notContain: $this->notContain,
            notMatchPattern: $pattern,
            mustBeExistingFile: $this->mustBeExistingFile,
            requiredExtension: $this->requiredExtension,
            requiredMimeType: $this->requiredMimeType
        );
    }

    public function fileMustExist(): self
    {
        return new self(
            toolName: $this->toolName,
            argumentName: $this->argumentName,
            min: $this->min,
            max: $this->max,
            notEqual: $this->notEqual,
            equal: $this->equal,
            notContain: $this->notContain,
            notMatchPattern: $this->notMatchPattern,
            mustBeExistingFile: true,
            requiredExtension: $this->requiredExtension,
            requiredMimeType: $this->requiredMimeType
        );
    }

    public function extensionMustBe(string $extension): self
    {
        return new self(
            toolName: $this->toolName,
            argumentName: $this->argumentName,
            min: $this->min,
            max: $this->max,
            notEqual: $this->notEqual,
            equal: $this->equal,
            notContain: $this->notContain,
            notMatchPattern: $this->notMatchPattern,
            mustBeExistingFile: $this->mustBeExistingFile,
            requiredExtension: ltrim(strtolower($extension), '.'),
            requiredMimeType: $this->requiredMimeType
        );
    }

    public function mimeTypeMustBe(string $mimeType): self
    {
        return new self(
            toolName: $this->toolName,
            argumentName: $this->argumentName,
            min: $this->min,
            max: $this->max,
            notEqual: $this->notEqual,
            equal: $this->equal,
            notContain: $this->notContain,
            notMatchPattern: $this->notMatchPattern,
            mustBeExistingFile: $this->mustBeExistingFile,
            requiredExtension: $this->requiredExtension,
            requiredMimeType: strtolower($mimeType)
        );
    }

    public function getToolName(): string
    {
        return $this->toolName;
    }

    public function getArgumentName(): string
    {
        return $this->argumentName;
    }


    public function isSatisfiedBy(mixed $value): bool
    {
        if (!is_null($this->min) && $value < $this->min) {
            return false;
        }

        if (!is_null($this->max) && $value > $this->max) {
            return false;
        }

        if (!is_null($this->notEqual) && $value === $this->notEqual) {
            return false;
        }

        if (!is_null($this->equal) && $value !== $this->equal) {
            return false;
        }

        if (!is_null($this->notContain) && str_contains($value, $this->notContain)) {
            return false;
        }

        if (!is_null($this->notMatchPattern) && is_string($value) && preg_match($this->notMatchPattern, $value) === 1) {
            return false;
        }

        if ($this->mustBeExistingFile) {
            if (!is_string($value) || !is_file($value) || !file_exists($value) || !is_readable($value)) {
                return false;
            }
        }

        if (!is_null($this->requiredExtension)) {
            if (!is_string($value)) {
                return false;
            }

            $extension = strtolower((string) pathinfo($value, PATHINFO_EXTENSION));
            if ($extension !== $this->requiredExtension) {
                return false;
            }
        }

        if (!is_null($this->requiredMimeType)) {
            if (!is_string($value) || !is_file($value) || !is_readable($value)) {
                return false;
            }

            $mimeType = null;
            if (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo !== false) {
                    $detected = finfo_file($finfo, $value);
                    finfo_close($finfo);
                    if (is_string($detected)) {
                        $mimeType = strtolower($detected);
                    }
                }
            }

            if ($mimeType === null && function_exists('mime_content_type')) {
                $detected = mime_content_type($value);
                if (is_string($detected)) {
                    $mimeType = strtolower($detected);
                }
            }

            if ($mimeType !== $this->requiredMimeType) {
                return false;
            }
        }

        return true;
    }
}
