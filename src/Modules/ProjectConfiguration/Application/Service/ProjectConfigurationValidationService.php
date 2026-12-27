<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureParameterDefinition;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Service\FeatureSetCompatibilityValidator;
use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Application\DTO\ProjectConfigurationValidationIssue;
use App\Modules\ProjectConfiguration\Application\DTO\ProjectConfigurationValidationResult;
use App\Modules\ProjectConfiguration\Application\Exception\ConfigurationSchemaVersionMismatchException;
use App\Modules\ProjectConfiguration\Application\Service\ProjectFeatureCompatibilityService;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectFeatureConfiguration;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectFeatureConfigurationRepositoryInterface;
use DomainException;
use InvalidArgumentException;

/**
 * Performs complete validation of all feature configurations belonging to a project.
 *
 * This service coordinates validation but does not own feature definitions,
 * dependency rules, device entities, or hardware compatibility rules.
 *
 * FeatureCatalog remains responsible for feature schemas and dependencies.
 * Device remains responsible for device lifecycle and ownership.
 * ProjectConfiguration validates the project-specific selections and values.
 *
 * Validation is read-only. It does not automatically change configuration
 * statuses or persist any changes.
 */
final readonly class ProjectConfigurationValidationService
{
    /**
     * Creates the project configuration validation service.
     *
     * @param ProjectFeatureConfigurationRepositoryInterface $configurationRepository
     *        Repository providing project feature configurations.
     * @param FeatureDefinitionRepositoryInterface $featureRepository
     *        Repository providing authoritative feature definitions.
     * @param FeatureParameterDefinitionRepositoryInterface $parameterRepository
     *        Repository providing authoritative parameter definitions.
     * @param DeviceReferenceValidatorInterface $deviceReferenceValidator
     *        Cross-module validator for device ownership.
     * @param ProjectFeatureCompatibilityService $compatibilityService
     *        Service coordinating FeatureCatalog compatibility validation.
     * @param FeatureSetCompatibilityValidator $compatibilityValidator
     *        FeatureCatalog validator used to determine whether compatibility
     *        issues are blocking.
     */
    public function __construct(private ProjectFeatureConfigurationRepositoryInterface $configurationRepository, private FeatureDefinitionRepositoryInterface $featureRepository, private FeatureParameterDefinitionRepositoryInterface $parameterRepository, private DeviceReferenceValidatorInterface $deviceReferenceValidator, private ProjectFeatureCompatibilityService $compatibilityService, private FeatureSetCompatibilityValidator $compatibilityValidator,) {
    }

    /**
     * Validates all feature configurations belonging to a project.
     *
     * The method collects compatibility, schema, parameter, and device
     * assignment issues. It returns a structured result and does not mutate
     * configuration entities.
     *
     * @param string $projectId Project identifier.
     *
     * @return ProjectConfigurationValidationResult Complete validation result.
     *
     * @throws DomainException If the project does not exist, or a selected
     *                         configuration references a missing feature.
     */
    public function validateProjectConfiguration(string $projectId,): ProjectConfigurationValidationResult {
        /*
         * Compatibility validation verifies project existence and resolves
         * all selected feature definitions before evaluating dependencies.
         */
        $compatibilityIssues = $this->compatibilityService->validateProjectFeatures($projectId);

        $hasBlockingCompatibilityIssues = $this->compatibilityValidator->hasBlockingIssues($compatibilityIssues);

        $configurations = $this->configurationRepository->findByProject($projectId);

        /** @var list<ProjectConfigurationValidationIssue> $issues */
        $issues = [];

        foreach ($configurations as $configuration) {

            $feature = $this->getFeatureDefinition($configuration);

            if ($feature === null) {
                throw new DomainException(sprintf('Feature definition "%s" referenced by configuration "%s" was not found.', $configuration->getFeatureDefinitionId(), $configuration->getId(),));
            }

            $schemaIsCurrent = $this->validateSchemaVersion($configuration, $feature, $issues,);

            /*
             * Current parameter definitions must not be applied to a
             * configuration using an older schema version. Its values need
             * an explicit migration before they can be validated safely.
             */
            if ($schemaIsCurrent) {
                $this->validateParameterValues($configuration, $feature, $issues,);
            }

            $this->validateDeviceAssignments($configuration, $projectId, $issues,);
        }

        return new ProjectConfigurationValidationResult($compatibilityIssues, $issues, $hasBlockingCompatibilityIssues,);
    }

    /**
     * Retrieves the feature definition referenced by a configuration.
     *
     * @param ProjectFeatureConfiguration $configuration Configuration to inspect.
     *
     * @return FeatureDefinition|null The feature definition, or null if missing.
     */
    private function getFeatureDefinition(ProjectFeatureConfiguration $configuration,): ?FeatureDefinition {

        return $this->featureRepository->findById($configuration->getFeatureDefinitionId(),);
    }

    /**
     * Checks whether the configuration uses the current feature schema version.
     *
     * An outdated version produces a blocking issue. The configuration is not
     * modified or silently upgraded.
     *
     * @param ProjectFeatureConfiguration $configuration Configuration to inspect.
     * @param FeatureDefinition $feature Current feature definition.
     * @param list<ProjectConfigurationValidationIssue> $issues Issues collected so far.
     *
     * @return bool True when the schema versions match.
     */
    private function validateSchemaVersion(ProjectFeatureConfiguration $configuration, FeatureDefinition $feature, array &$issues,): bool {

        $configurationVersion = $configuration->getConfigurationSchemaVersion();
        $currentVersion = $feature->getConfigurationSchemaVersion();

        if ($configurationVersion === $currentVersion) {
            return true;
        }

        $exception = new ConfigurationSchemaVersionMismatchException($configurationVersion, $currentVersion,);

        $issues[] = new ProjectConfigurationValidationIssue(code: 'CONFIGURATION_SCHEMA_VERSION_MISMATCH', message: $exception->getMessage(), blocking: true, featureConfigurationId: $configuration->getId(),);

        return false;
    }

    /**
     * Validates all stored and required parameter values for a feature.
     *
     * Every parameter definition is checked against the project's stored
     * values. When no value is stored, a valid default can satisfy a required
     * parameter. Defaults are validated but are not written into the project.
     *
     * @param ProjectFeatureConfiguration $configuration Configuration being checked.
     * @param FeatureDefinition $feature Feature owning the parameter definitions.
     * @param list<ProjectConfigurationValidationIssue> $issues Issues collected so far.
     */
    private function validateParameterValues(ProjectFeatureConfiguration $configuration, FeatureDefinition $feature, array &$issues,): void {

        $storedValues = [];

        foreach ($configuration->getParameterValues() as $parameterValue) {
            $storedValues[$parameterValue->getParameterDefinitionId()] = $parameterValue;
        }

        $definitions = $this->parameterRepository->findByFeature($feature);

        $knownParameterIds = [];

        foreach ($definitions as $parameter) {

            $parameterId = $parameter->getId();

            $knownParameterIds[$parameterId] = true;

            if (isset($storedValues[$parameterId])) {

                $this->validateStoredParameterValue($configuration, $parameter, $storedValues[$parameterId]->getValue(), $issues,);

                continue;
            }

            $this->validateMissingParameterValue($configuration, $parameter, $issues,);
        }

        /*
         * Detect stored values whose parameter definitions are no longer
         * present in the selected feature's current schema.
         */
        foreach ($storedValues as $parameterId => $parameterValue) {

            if (isset($knownParameterIds[$parameterId])) {
                continue;
            }

            $issues[] = new ProjectConfigurationValidationIssue(
                code: 'UNKNOWN_FEATURE_PARAMETER_VALUE',
                message: sprintf('Stored parameter value "%s" does not belong to the current schema of feature "%s".', $parameterId, $feature->getCode(),),
                blocking: true,
                featureConfigurationId: $configuration->getId(),
                parameterDefinitionId: $parameterId,
            );
        }
    }

    /**
     * Validates a stored project-specific parameter value.
     *
     * @param ProjectFeatureConfiguration $configuration Owning configuration.
     * @param FeatureParameterDefinition $parameter Authoritative parameter definition.
     * @param mixed $value Stored project-specific value.
     * @param list<ProjectConfigurationValidationIssue> $issues Issues collected so far.
     */
    private function validateStoredParameterValue(ProjectFeatureConfiguration $configuration, FeatureParameterDefinition $parameter, mixed $value, array &$issues,): void {

        try {
            $parameter->validateValue($value);
        }
        catch (InvalidArgumentException | DomainException $exception) {

            $issues[] = new ProjectConfigurationValidationIssue(
                code: 'INVALID_FEATURE_PARAMETER_VALUE',
                message: sprintf('Parameter "%s" is invalid: %s', $parameter->getCode(), $exception->getMessage(),),
                blocking: true,
                featureConfigurationId: $configuration->getId(),
                parameterDefinitionId: $parameter->getId(),
            );
        }
    }

    /**
     * Checks whether a missing parameter has a valid default value.
     *
     * Optional parameters without a stored value are accepted.
     * Required parameters without a stored value must have a valid default.
     *
     * @param ProjectFeatureConfiguration $configuration Owning configuration.
     * @param FeatureParameterDefinition $parameter Parameter definition.
     * @param list<ProjectConfigurationValidationIssue> $issues Issues collected so far.
     */
    private function validateMissingParameterValue(ProjectFeatureConfiguration $configuration, FeatureParameterDefinition $parameter, array &$issues,): void {

        if (!$parameter->isRequired()) {
            return;
        }

        $defaultValue = $parameter->getDefaultValue();

        if ($defaultValue === null) {

            $issues[] = new ProjectConfigurationValidationIssue(
                code: 'REQUIRED_FEATURE_PARAMETER_MISSING',
                message: sprintf('Required parameter "%s" has no stored value or default value.', $parameter->getCode(),),
                blocking: true,
                featureConfigurationId: $configuration->getId(),
                parameterDefinitionId: $parameter->getId(),
            );

            return;
        }

        try {

            $parameter->validateValue($defaultValue);
        }
        catch (InvalidArgumentException | DomainException $exception) {

            $issues[] = new ProjectConfigurationValidationIssue(
                code: 'INVALID_FEATURE_PARAMETER_DEFAULT',
                message: sprintf('The default value for required parameter "%s" is invalid: %s', $parameter->getCode(), $exception->getMessage(),),
                blocking: true,
                featureConfigurationId: $configuration->getId(),
                parameterDefinitionId: $parameter->getId(),
            );
        }
    }

    /**
     * Validates device ownership for every assignment in a configuration.
     *
     * Inactive assignments are also checked because they remain stored
     * configuration relationships and may subsequently be reactivated.
     *
     * @param ProjectFeatureConfiguration $configuration Configuration being checked.
     * @param string $projectId Expected owning project identifier.
     * @param list<ProjectConfigurationValidationIssue> $issues Issues collected so far.
     */
    private function validateDeviceAssignments(ProjectFeatureConfiguration $configuration, string $projectId, array &$issues,): void {

        foreach ($configuration->getDeviceAssignments() as $assignment) {
            try {
                $this->deviceReferenceValidator->assertBelongsToProject($assignment->getDeviceId(), $projectId,);
            }
            catch (DomainException $exception) {

                $issues[] = new ProjectConfigurationValidationIssue(code: 'INVALID_FEATURE_DEVICE_ASSIGNMENT', message: $exception->getMessage(), blocking: true, featureConfigurationId: $configuration->getId(),);
            }
        }
    }
}
