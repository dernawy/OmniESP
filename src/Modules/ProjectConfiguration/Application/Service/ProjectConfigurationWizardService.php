<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Service;

use App\Modules\ProjectConfiguration\Application\DTO\ProjectConfigurationWizardState;
use App\Modules\ProjectConfiguration\Domain\Enum\FeatureAssignmentRole;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectFeatureConfiguration;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectFeatureConfigurationRepositoryInterface;
use DomainException;

/**
 * Coordinates the application operations used by the project configuration wizard.
 *
 * This service acts as an application-layer facade. It delegates feature
 * selection, parameter management, device assignment and lifecycle operations
 * to their dedicated services.
 *
 * It deliberately does not create or manage Project or Device entities.
 * Those modules remain the owners of their respective domain models.
 */
final readonly class ProjectConfigurationWizardService
{
    public function __construct(private ProjectFeatureConfigurationRepositoryInterface $configurationRepository, private FeatureSelectionManagementService $featureSelectionService, private FeatureParameterValueManagementService $parameterValueService, private FeatureDeviceAssignmentManagementService $deviceAssignmentService, private ProjectConfigurationLifecycleService $lifecycleService,) {
    }

    /**
     * Loads the current wizard state for a project.
     *
     * The validation result is not recalculated automatically. Use
     * validateProject() when the wizard needs a fresh validation result.
     *
     * @throws DomainException When a stored configuration cannot be retrieved.
     */
    public function getState(string $projectId): ProjectConfigurationWizardState
    {
        $this->assertProjectIdentifier($projectId);

        return new ProjectConfigurationWizardState($projectId, $this->configurationRepository->findByProject($projectId),);
    }

    /**
     * Loads the wizard state and performs a fresh configuration validation.
     *
     * Validation also synchronizes the lifecycle status of configurations
     * through ProjectConfigurationLifecycleService.
     */
    public function validateProject(string $projectId): ProjectConfigurationWizardState
    {
        $this->assertProjectIdentifier($projectId);

        $validationResult = $this->lifecycleService->validateAndSynchronize($projectId);

        return new ProjectConfigurationWizardState($projectId, $this->configurationRepository->findByProject($projectId), $validationResult,);
    }

    /**
     * Adds a feature to the project's configuration.
     *
     * Feature availability, duplicate selection and project-reference checks
     * are delegated to FeatureSelectionManagementService.
     */
    public function selectFeature(string $projectId, string $featureDefinitionId, int $position = 0,): ProjectFeatureConfiguration {

        $this->assertProjectIdentifier($projectId);

        return $this->featureSelectionService->selectFeature($projectId, $featureDefinitionId, $position,);
    }

    /**
     * Removes a selected feature configuration from the project.
     *
     * The delegated service verifies that the configuration belongs to
     * the supplied project before removing it.
     */
    public function removeFeature(string $projectId, string $configurationId,): void {

        $this->assertProjectIdentifier($projectId);

        $this->featureSelectionService->removeFeature($projectId, $configurationId,);
    }

    /**
     * Saves a parameter value for a selected feature configuration.
     *
     * Parameter ownership, schema version and value validation are handled
     * by FeatureParameterValueManagementService.
     */
    public function setParameterValue(string $configurationId, string $parameterDefinitionId, mixed $value,): void {

        $this->parameterValueService->setParameterValue($configurationId, $parameterDefinitionId, $value,);
    }

    /**
     * Removes a previously saved parameter value.
     */
    public function removeParameterValue(string $configurationId, string $parameterDefinitionId,): void {

        $this->parameterValueService->removeParameterValue($configurationId, $parameterDefinitionId,);
    }

    /**
     * Assigns a project device to a selected feature configuration.
     *
     * Device ownership and project membership are delegated to the
     * DeviceReferenceValidatorInterface implementation when that adapter
     * becomes available.
     */
    public function assignDevice(string $configurationId, string $deviceId, FeatureAssignmentRole $role = FeatureAssignmentRole::PRIMARY, bool $active = true,): void {

        $this->deviceAssignmentService->assignDevice($configurationId, $deviceId, $role, $active,);
    }

    /**
     * Removes a device assignment from a feature configuration.
     */
    public function removeDeviceAssignment(string $configurationId, string $assignmentId,): void {

        $this->deviceAssignmentService->removeAssignment($configurationId, $assignmentId,);
    }

    /**
     * Changes the role of an existing device assignment.
     */
    public function changeDeviceAssignmentRole(string $configurationId, string $assignmentId, FeatureAssignmentRole $role,): void {

        $this->deviceAssignmentService->changeAssignmentRole($configurationId, $assignmentId, $role,);
    }

    /**
     * Marks an existing device assignment as active.
     */
    public function activateDeviceAssignment(string $configurationId, string $assignmentId,): void {

        $this->deviceAssignmentService->activateAssignment($configurationId, $assignmentId,);
    }

    /**
     * Marks an existing device assignment as inactive.
     */
    public function deactivateDeviceAssignment(string $configurationId, string $assignmentId,): void {

        $this->deviceAssignmentService->deactivateAssignment($configurationId, $assignmentId,);
    }

    /**
     * Marks a validated feature configuration as ready.
     */
    public function markConfigurationReady(string $configurationId): void
    {
        $this->lifecycleService->markReady($configurationId);
    }

    /**
     * Reopens a feature configuration so it can be edited again.
     */
    public function reopenConfiguration(string $configurationId): void
    {
        $this->lifecycleService->reopen($configurationId);
    }

    /**
     * Ensures that a project identifier is not empty.
     *
     * Actual project existence validation remains the responsibility of
     * ProjectReferenceValidatorInterface and its future Project module adapter.
     *
     * @throws DomainException When the identifier is empty.
     */
    private function assertProjectIdentifier(string $projectId): void
    {
        if (trim($projectId) === '') {
            throw new DomainException('The project identifier cannot be empty.');
        }
    }
}
