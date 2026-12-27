<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\ValueObject;

use App\Modules\Hardware\Domain\Enum\HardwareValidationLevel;
use App\Modules\Hardware\Domain\Enum\HardwareValidationSeverity;

/**
 * Represents one hardware compatibility validation issue.
 *
 * Issues are immutable and contain a stable code so the presentation layer
 * can translate messages or provide contextual guidance without relying
 * on the message text.
 */
final readonly class HardwareValidationIssue
{
    /**
     * @param array<string, scalar|null> $context
     */
    public function __construct(private string $code, private HardwareValidationLevel $level, private HardwareValidationSeverity $severity, private string $message, private ?string $suggestion = null, private array $context = [],) {
        if (trim($this->code) === '') {
            throw new \InvalidArgumentException('A validation issue code is required.');
        }

        if (trim($this->message) === '') {
            throw new \InvalidArgumentException('A validation issue message is required.');
        }
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLevel(): HardwareValidationLevel
    {
        return $this->level;
    }

    public function getSeverity(): HardwareValidationSeverity
    {
        return $this->severity;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getSuggestion(): ?string
    {
        return $this->suggestion;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    public function isBlocking(): bool
    {
        return $this->severity === HardwareValidationSeverity::ERROR;
    }
}
