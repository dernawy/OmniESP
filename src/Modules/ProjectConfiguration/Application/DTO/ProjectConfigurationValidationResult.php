<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\DTO;

use App\Modules\FeatureCatalog\Domain\ValueObject\FeatureCompatibilityIssue;

/**
 * Contains the complete validation outcome for a project's feature configuration.
 *
 * Compatibility issues retain their original FeatureCatalog type.
 * Project-specific issues are represented by ProjectConfigurationValidationIssue.
 *
 * This result is immutable and does not modify project configuration entities.
 */
final readonly class ProjectConfigurationValidationResult
{
    /**
     * Creates a complete project configuration validation result.
     *
     * @param list<FeatureCompatibilityIssue> $compatibilityIssues
     *        Issues reported by FeatureCatalog.
     * @param list<ProjectConfigurationValidationIssue> $configurationIssues
     *        Issues detected by ProjectConfiguration.
     * @param bool $hasBlockingCompatibilityIssues Whether FeatureCatalog
     *        reported any blocking compatibility issue.
     */
    public function __construct(private array $compatibilityIssues, private array $configurationIssues, private bool $hasBlockingCompatibilityIssues,) {
    }

    /**
     * Returns FeatureCatalog compatibility issues.
     *
     * @return list<FeatureCompatibilityIssue>
     */
    public function getCompatibilityIssues(): array
    {
        return $this->compatibilityIssues;
    }

    /**
     * Returns project-specific configuration issues.
     *
     * @return list<ProjectConfigurationValidationIssue>
     */
    public function getConfigurationIssues(): array
    {
        return $this->configurationIssues;
    }

    /**
     * Determines whether the configuration has any blocking issues.
     *
     * Warnings do not make the configuration invalid.
     */
    public function isValid(): bool
    {
        if ($this->hasBlockingCompatibilityIssues) {
            return false;
        }

        foreach ($this->configurationIssues as $issue) {
            if ($issue->isBlocking()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Determines whether any validation issue was reported.
     */
    public function hasIssues(): bool
    {
        return $this->compatibilityIssues !== [] || $this->configurationIssues !== [];
    }
}
