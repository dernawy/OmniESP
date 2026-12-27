<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\DTO;

/**
 * Represents a validation issue specific to a project feature configuration.
 *
 * This DTO is owned by ProjectConfiguration. FeatureCatalog compatibility
 * issues are retained in their original FeatureCatalog representation.
 */
final readonly class ProjectConfigurationValidationIssue
{
    /**
     * Creates a project configuration validation issue.
     *
     * @param string $code Stable machine-readable issue code.
     * @param string $message Human-readable explanation.
     * @param bool $blocking Whether this issue prevents successful validation.
     * @param string|null $featureConfigurationId Related configuration identifier.
     * @param string|null $parameterDefinitionId Related parameter identifier.
     */
    public function __construct(private string $code, private string $message, private bool $blocking = true, private ?string $featureConfigurationId = null, private ?string $parameterDefinitionId = null,) {
    }

    /**
     * Returns the stable issue code.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Returns the human-readable issue description.
     */
    public function getMessage(): string
    {
        return $this->message;
    }

    /**
     * Determines whether this issue prevents successful validation.
     */
    public function isBlocking(): bool
    {
        return $this->blocking;
    }

    /**
     * Returns the related project feature configuration identifier.
     */
    public function getFeatureConfigurationId(): ?string
    {
        return $this->featureConfigurationId;
    }

    /**
     * Returns the related parameter definition identifier.
     */
    public function getParameterDefinitionId(): ?string
    {
        return $this->parameterDefinitionId;
    }
}
