<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\DTO;

use App\Modules\ProjectConfiguration\Domain\Entity\ProjectFeatureConfiguration;

/**
 * Represents the data required to render the ProjectConfiguration wizard.
 *
 * This DTO is a read-only snapshot of the selected feature configurations
 * and, when requested, the latest project configuration validation result.
 *
 * It does not own project data or device data. Those remain responsibilities
 * of their respective modules.
 */
final readonly class ProjectConfigurationWizardState
{
    /**
     * @param list<ProjectFeatureConfiguration> $configurations
     *        Feature configurations currently selected for the project.
     * @param ProjectConfigurationValidationResult|null $validationResult
     *        Latest validation result, or null if validation has not run.
     */
    public function __construct(
        private string $projectId,
        private array $configurations,
        private ?ProjectConfigurationValidationResult $validationResult = null,
    ) {
    }

    /**
     * Returns the identifier of the project being configured.
     */
    public function getProjectId(): string
    {
        return $this->projectId;
    }

    /**
     * Returns all feature configurations selected for the project.
     *
     * @return list<ProjectFeatureConfiguration>
     */
    public function getConfigurations(): array
    {
        return $this->configurations;
    }

    /**
     * Returns the latest validation result, if one is available.
     */
    public function getValidationResult(): ?ProjectConfigurationValidationResult
    {
        return $this->validationResult;
    }

    /**
     * Indicates whether the wizard has a validation result.
     */
    public function hasValidationResult(): bool
    {
        return $this->validationResult !== null;
    }

    /**
     * Indicates whether the latest validation result contains no blocking issues.
     *
     * A missing validation result is not considered valid.
     */
    public function isValid(): bool
    {
        return $this->validationResult?->isValid() ?? false;
    }

    /**
     * Indicates whether at least one feature has been selected.
     */
    public function hasSelectedFeatures(): bool
    {
        return $this->configurations !== [];
    }
}
