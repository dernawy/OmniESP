<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\ValueObject;

use App\Modules\Hardware\Domain\Enum\HardwareValidationLevel;
use App\Modules\Hardware\Domain\Enum\HardwareValidationMoment;
use App\Modules\Hardware\Domain\Enum\HardwareValidationSeverity;

/**
 * Holds the complete result of one hardware compatibility validation run.
 *
 * A result is valid when it contains no blocking errors. Warnings and
 * informational messages remain visible but do not automatically prevent
 * the configuration from proceeding.
 */
final readonly class HardwareValidationResult
{
    /**
     * @param list<HardwareValidationIssue> $issues
     */
    public function __construct(private HardwareValidationMoment $moment, private array $issues,) {

        foreach ($this->issues as $issue) {
            if (!$issue instanceof HardwareValidationIssue) {
                throw new \InvalidArgumentException('Every validation result entry must be a HardwareValidationIssue.');
            }
        }
    }

    public function getMoment(): HardwareValidationMoment
    {
        return $this->moment;
    }

    /**
     * @return list<HardwareValidationIssue>
     */
    public function getIssues(): array
    {
        return $this->issues;
    }

    public function isValid(): bool
    {
        foreach ($this->issues as $issue) {

            if ($issue->isBlocking()) {
                return false;
            }
        }

        return true;
    }

    public function hasWarnings(): bool
    {
        foreach ($this->issues as $issue) {

            if ($issue->getSeverity() === HardwareValidationSeverity::WARNING) {
                return true;
            }
        }

        return false;
    }

    public function hasErrors(): bool
    {
        return !$this->isValid();
    }

    /**
     * Returns issues belonging to one validation layer.
     *
     * @return list<HardwareValidationIssue>
     */
    public function getIssuesForLevel(HardwareValidationLevel $level): array
    {
        return array_values(array_filter($this->issues, static fn (HardwareValidationIssue $issue): bool => $issue->getLevel() === $level));
    }

    /**
     * Returns the number of blocking errors in this result.
     */
    public function getErrorCount(): int
    {
        return count(array_filter($this->issues, static fn (HardwareValidationIssue $issue): bool => $issue->isBlocking()));
    }

    /**
     * Returns the number of warnings in this result.
     */
    public function getWarningCount(): int
    {
        return count(array_filter($this->issues, static fn (HardwareValidationIssue $issue): bool => $issue->getSeverity() === HardwareValidationSeverity::WARNING));
    }
}
