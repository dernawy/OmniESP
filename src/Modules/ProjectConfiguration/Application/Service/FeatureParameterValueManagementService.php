<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureParameterDefinition;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use App\Modules\ProjectConfiguration\Application\Exception\ConfigurationSchemaVersionMismatchException;
use App\Modules\ProjectConfiguration\Domain\Entity\FeatureParameterValue;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectFeatureConfiguration;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectFeatureConfigurationRepositoryInterface;
use DomainException;

/**
 * Manages project-specific values for parameters defined in FeatureCatalog.
 *
 * FeatureCatalog remains the authoritative owner of parameter definitions
 * and validation rules. This service stores only the values selected for a
 * particular project feature configuration.
 *
 * All modifications are performed through the ProjectFeatureConfiguration
 * aggregate so its editability rules and child-change tracking are preserved.
 */
final readonly class FeatureParameterValueManagementService
{
    /**
     * Creates the parameter value management service.
     *
     * @param ProjectFeatureConfigurationRepositoryInterface $configurationRepository
     *        Repository used to retrieve and persist project feature configurations.
     * @param FeatureDefinitionRepositoryInterface $featureRepository
     *        Repository used to retrieve the current feature schema.
     * @param FeatureParameterDefinitionRepositoryInterface $parameterRepository
     *        Repository used to retrieve authoritative parameter definitions.
     */
    public function __construct(private ProjectFeatureConfigurationRepositoryInterface $configurationRepository, private FeatureDefinitionRepositoryInterface $featureRepository, private FeatureParameterDefinitionRepositoryInterface $parameterRepository,) {
    }

    /**
     * Sets or updates a parameter value in a project feature configuration.
     *
     * The parameter must belong to the feature selected by the configuration.
     * Its value is validated against the current FeatureCatalog definition
     * before any modification is made.
     *
     * A configuration with an outdated schema version cannot be modified.
     *
     * @param string $configurationId Project feature configuration identifier.
     * @param string $parameterDefinitionId FeatureCatalog parameter identifier.
     * @param mixed $value Project-specific parameter value.
     *
     * @return FeatureParameterValue The created or updated parameter value.
     *
     * @throws DomainException If the configuration, feature, or parameter does
     *                         not exist, the parameter belongs to another
     *                         feature, or the configuration cannot be edited.
     * @throws ConfigurationSchemaVersionMismatchException If the configuration
     *                         schema version differs from the current feature schema.
     */
    public function setParameterValue(string $configurationId, string $parameterDefinitionId, mixed $value,): FeatureParameterValue {

        $configuration = $this->getConfiguration($configurationId);

        $configuration->assertEditable();

        $feature = $this->getCurrentFeature($configuration);

        $this->assertSchemaVersionIsCurrent($configuration, $feature);

        $parameter = $this->getParameterDefinition($parameterDefinitionId);

        $this->assertParameterBelongsToFeature($parameter, $configuration);

        /*
         * Validate before changing the aggregate. A validation exception
         * therefore leaves the existing persisted value untouched.
         */
        $parameter->validateValue($value);

        foreach ($configuration->getParameterValues() as $existingValue) {

            if ($existingValue->getParameterDefinitionId() === $parameter->getId()) {
                $existingValue->changeValue($value);

                $this->configurationRepository->save($configuration);

                return $existingValue;
            }
        }

        $parameterValue = new FeatureParameterValue($configuration, $parameter->getId(), $value,);

        $configuration->addParameterValue($parameterValue);

        $this->configurationRepository->save($configuration);

        return $parameterValue;
    }

    /**
     * Removes a parameter value from a project feature configuration.
     *
     * This removes only the project's stored value. It does not delete or
     * modify the reusable parameter definition in FeatureCatalog.
     *
     * @param string $configurationId Project feature configuration identifier.
     * @param string $parameterDefinitionId FeatureCatalog parameter identifier.
     *
     * @throws DomainException If the configuration does not exist, cannot be
     *                         edited, or does not contain the requested value.
     * @throws ConfigurationSchemaVersionMismatchException If the configuration
     *                         schema version differs from the current feature schema.
     */
    public function removeParameterValue(string $configurationId, string $parameterDefinitionId,): void {

        $configuration = $this->getConfiguration($configurationId);

        $configuration->assertEditable();

        $feature = $this->getCurrentFeature($configuration);

        $this->assertSchemaVersionIsCurrent($configuration, $feature);

        $parameter = $this->getParameterDefinition($parameterDefinitionId);

        $this->assertParameterBelongsToFeature($parameter, $configuration);

        foreach ($configuration->getParameterValues() as $parameterValue) {

            if ($parameterValue->getParameterDefinitionId() === $parameter->getId()) {
                $configuration->removeParameterValue($parameterValue);

                $this->configurationRepository->save($configuration);

                return;
            }
        }

        throw new DomainException(sprintf('Parameter "%s" has no stored value in configuration "%s".', $parameterDefinitionId, $configurationId,));
    }

    /**
     * Retrieves a project feature configuration or throws when it is missing.
     *
     * @param string $configurationId Configuration identifier.
     *
     * @return ProjectFeatureConfiguration The requested configuration.
     *
     * @throws DomainException If the configuration does not exist.
     */
    private function getConfiguration(string $configurationId): ProjectFeatureConfiguration
    {
        $configuration = $this->configurationRepository->findById($configurationId);

        if ($configuration === null) {
            throw new DomainException(sprintf('Project feature configuration "%s" was not found.', $configurationId,));
        }

        return $configuration;
    }

    /**
     * Retrieves the current FeatureCatalog feature definition.
     *
     * @param ProjectFeatureConfiguration $configuration Configuration being modified.
     *
     * @return FeatureDefinition
     *
     * @throws DomainException If the referenced feature definition no longer exists.
     */
    private function getCurrentFeature(ProjectFeatureConfiguration $configuration,): FeatureDefinition {

        $feature = $this->featureRepository->findById($configuration->getFeatureDefinitionId(),);

        if ($feature === null) {
            throw new DomainException(sprintf('Feature definition "%s" referenced by configuration "%s" was not found.', $configuration->getFeatureDefinitionId(), $configuration->getId(),));
        }

        return $feature;
    }

    /**
     * Retrieves an authoritative FeatureCatalog parameter definition.
     *
     * @param string $parameterDefinitionId Parameter definition identifier.
     *
     * @return FeatureParameterDefinition The requested parameter definition.
     *
     * @throws DomainException If the parameter definition does not exist.
     */
    private function getParameterDefinition(string $parameterDefinitionId,): FeatureParameterDefinition {

        $parameter = $this->parameterRepository->findById($parameterDefinitionId);

        if ($parameter === null) {
            throw new DomainException(sprintf('Feature parameter definition "%s" was not found.', $parameterDefinitionId,));
        }

        return $parameter;
    }

    /**
     * Ensures that the parameter definition belongs to the selected feature.
     *
     * A parameter from another feature must never be stored in this
     * configuration, even if its identifier is otherwise valid.
     *
     * @param FeatureParameterDefinition $parameter Parameter definition to check.
     * @param ProjectFeatureConfiguration $configuration Target configuration.
     *
     * @throws DomainException If the parameter belongs to another feature.
     */
    private function assertParameterBelongsToFeature(FeatureParameterDefinition $parameter, ProjectFeatureConfiguration $configuration,): void {

        $parameterFeatureId = $parameter->getFeature()->getId();

        if ($parameterFeatureId !== $configuration->getFeatureDefinitionId()) {
            throw new DomainException(sprintf('Parameter "%s" does not belong to feature "%s".', $parameter->getId(), $configuration->getFeatureDefinitionId(),));
        }
    }

    /**
     * Prevents edits against a parameter schema newer than the stored version.
     *
     * Schema changes must be handled through an explicit migration process.
     * Silently updating the version here could make existing values invalid
     * or change their meaning.
     *
     * @param ProjectFeatureConfiguration $configuration Configuration being modified.
     * @param \App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition $feature
     *        Current feature definition from FeatureCatalog.
     *
     * @throws ConfigurationSchemaVersionMismatchException If versions differ.
     */
    private function assertSchemaVersionIsCurrent(ProjectFeatureConfiguration $configuration, \App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition $feature,): void {

        $configurationVersion = $configuration->getConfigurationSchemaVersion();
        $currentVersion = $feature->getConfigurationSchemaVersion();

        if ($configurationVersion !== $currentVersion) {
            throw new ConfigurationSchemaVersionMismatchException($configurationVersion, $currentVersion,);
        }
    }
}
