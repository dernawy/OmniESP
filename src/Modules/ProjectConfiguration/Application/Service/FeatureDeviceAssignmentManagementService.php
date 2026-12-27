<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Service;

use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Domain\Entity\FeatureDeviceAssignment;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectFeatureConfiguration;
use App\Modules\ProjectConfiguration\Domain\Enum\FeatureAssignmentRole;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectFeatureConfigurationRepositoryInterface;

/**
 * Manages assignments between selected features and logical project devices.
 *
 * All assignment changes are performed through the owning
 * ProjectFeatureConfiguration aggregate.
 */
final readonly class FeatureDeviceAssignmentManagementService
{
    /**
     * Initializes the feature device assignment service.
     */
    public function __construct(private ProjectFeatureConfigurationRepositoryInterface $configurationRepository, private DeviceReferenceValidatorInterface $deviceValidator) {
    }

    /**
     * Assigns a logical device to a selected feature.
     *
     * The Device module contract verifies that the device belongs to
     * the same project as the feature configuration.
     *
     * @param string $configurationId Feature configuration UUID.
     * @param string $deviceId Logical device UUID.
     * @param FeatureAssignmentRole $role Functional assignment role.
     * @param bool $active Whether the assignment should initially be active.
     *
     * @return FeatureDeviceAssignment The created assignment.
     *
     * @throws \DomainException When the configuration or device is invalid,
     *                          the device belongs to another project, or
     *                          the device is already assigned.
     */
    public function assignDevice(string $configurationId, string $deviceId, FeatureAssignmentRole $role = FeatureAssignmentRole::PRIMARY, bool $active = true): FeatureDeviceAssignment {

        $configuration = $this->getConfiguration($configurationId);

        $configuration->assertEditable();

        $this->deviceValidator->assertBelongsToProject($deviceId, $configuration->getProjectId());

        $assignment = new FeatureDeviceAssignment($configuration, $deviceId, $role, $active);

        $configuration->addDeviceAssignment($assignment);

        $this->configurationRepository->save($configuration);

        return $assignment;
    }

    /**
     * Removes a device assignment from a feature configuration.
     *
     * The assignment is located inside the aggregate, preventing an
     * assignment from another configuration from being removed.
     *
     * @param string $configurationId Feature configuration UUID.
     * @param string $assignmentId Assignment UUID.
     *
     * @throws \DomainException When the configuration or assignment
     *                          does not exist or the configuration
     *                          is not editable.
     */
    public function removeAssignment(string $configurationId, string $assignmentId): void {

        $configuration = $this->getConfiguration($configurationId);

        $configuration->assertEditable();

        foreach ($configuration->getDeviceAssignments() as $assignment) {

            if ($assignment->getId() === $assignmentId) {
                $configuration->removeDeviceAssignment($assignment);

                $this->configurationRepository->save($configuration);

                return;
            }
        }

        throw new \DomainException('The device assignment does not belong to this configuration.');
    }

    /**
     * Changes the functional role of an existing device assignment.
     *
     * @param string $configurationId Feature configuration UUID.
     * @param string $assignmentId Assignment UUID.
     * @param FeatureAssignmentRole $role New assignment role.
     *
     * @throws \DomainException When the configuration or assignment
     *                          does not exist or the configuration
     *                          is not editable.
     */
    public function changeAssignmentRole(string $configurationId, string $assignmentId, FeatureAssignmentRole $role): void {

        $configuration = $this->getConfiguration($configurationId);

        foreach ($configuration->getDeviceAssignments() as $assignment) {

            if ($assignment->getId() === $assignmentId) {
                $assignment->changeRole($role);

                $this->configurationRepository->save($configuration);

                return;
            }
        }

        throw new \DomainException(
            'The device assignment does not belong to this configuration.'
        );
    }

    /**
     * Activates an existing device assignment.
     *
     * @param string $configurationId Feature configuration UUID.
     * @param string $assignmentId Assignment UUID.
     *
     * @throws \DomainException When the configuration or assignment
     *                          does not exist or the configuration
     *                          is not editable.
     */
    public function activateAssignment(string $configurationId, string $assignmentId): void {

        $this->changeAssignmentStatus($configurationId, $assignmentId, true);
    }

    /**
     * Deactivates an existing device assignment.
     *
     * This does not deactivate the device itself.
     *
     * @param string $configurationId Feature configuration UUID.
     * @param string $assignmentId Assignment UUID.
     *
     * @throws \DomainException When the configuration or assignment
     *                          does not exist or the configuration
     *                          is not editable.
     */
    public function deactivateAssignment(string $configurationId, string $assignmentId): void {

        $this->changeAssignmentStatus($configurationId, $assignmentId, false);
    }

    /**
     * Finds a configuration and verifies that it exists.
     *
     * @throws \DomainException When the configuration does not exist.
     */
    private function getConfiguration(string $configurationId): ProjectFeatureConfiguration {

        $configuration = $this->configurationRepository->findById($configurationId);

        if ($configuration === null) {
            throw new \DomainException('The feature configuration does not exist.');
        }

        return $configuration;
    }

    /**
     * Changes the active status of a device assignment.
     *
     * @param string $configurationId Feature configuration UUID.
     * @param string $assignmentId Assignment UUID.
     * @param bool $active Desired active status.
     *
     * @throws \DomainException When the assignment is not found or
     *                          the configuration is not editable.
     */
    private function changeAssignmentStatus(string $configurationId, string $assignmentId, bool $active): void {

        $configuration = $this->getConfiguration($configurationId);

        foreach ($configuration->getDeviceAssignments() as $assignment) {

            if ($assignment->getId() !== $assignmentId) {
                continue;
            }

            if ($active) {
                $assignment->activate();
            }
            else
            {
                $assignment->deactivate();
            }

            $this->configurationRepository->save($configuration);

            return;
        }

        throw new \DomainException('The device assignment does not belong to this configuration.');
    }
}
