<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\ValueObject;

use App\Modules\FeatureCatalog\Domain\Enum\FeatureCompatibilityIssueSeverity;
use InvalidArgumentException;

/**
 * Represents an issue discovered while checking a collection of features.
 *
 * This immutable value object contains enough information for an application
 * layer or user interface to explain the compatibility result.
 */
final readonly class FeatureCompatibilityIssue
{
    /**
     * Creates a compatibility issue.
     *
     * @throws InvalidArgumentException When required information is invalid.
     */
    public function __construct(private string $code, private FeatureCompatibilityIssueSeverity $severity, private string $sourceFeatureCode, private ?string $relatedFeatureCode, private string $message) {

        if (trim($this->code) === '') {
            throw new InvalidArgumentException('A compatibility issue code cannot be empty.');
        }

        if (trim($this->sourceFeatureCode) === '') {
            throw new InvalidArgumentException('The source feature code cannot be empty.');
        }

        if (trim($this->message) === '') {
            throw new InvalidArgumentException('A compatibility issue message cannot be empty.');
        }
    }

    /**
     * Returns the machine-readable issue code.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Returns the issue severity.
     */
    public function getSeverity(): FeatureCompatibilityIssueSeverity
    {
        return $this->severity;
    }

    /**
     * Returns the source feature code.
     */
    public function getSourceFeatureCode(): string
    {
        return $this->sourceFeatureCode;
    }

    /**
     * Returns the related feature code, when applicable.
     */
    public function getRelatedFeatureCode(): ?string
    {
        return $this->relatedFeatureCode;
    }

    /**
     * Returns the human-readable explanation.
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * Indicates whether this issue prevents a valid configuration.
     */
    public function isBlocking(): bool
    {
        return $this->severity === FeatureCompatibilityIssueSeverity::ERROR;
    }
}
