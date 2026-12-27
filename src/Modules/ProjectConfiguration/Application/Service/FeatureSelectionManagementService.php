<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\ProjectConfiguration\Application\Contract\ProjectReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectFeatureConfiguration;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectFeatureConfigurationRepositoryInterface;

/**
 * Manages the selection and removal of features in projects.
 *
 * Feature definitions remain owned by FeatureCatalog. Project existence
 * is verified through the Project module application contract.
 */
final readonly class FeatureSelectionManagementService
{
    /**
     * Initializes the feature selection management service.
     */
    public function __construct(private ProjectFeatureConfigurationRepositoryInterface $configurationRepository, private FeatureDefinitionRepositoryInterface $featureRepository, private ProjectReferenceValidatorInterface $projectValidator) {
    }

    /**
     * Selects a catalog feature for an existing project.
     *
     * Only selectable FeatureCatalog definitions can be selected.
     * A project cannot select the same feature definition more than once.
     *
     * @param string $projectId Project UUID.
     * @param string $featureDefinitionId FeatureCatalog definition UUID.
     * @param int $position Display and processing position.
     *
     * @return ProjectFeatureConfiguration The newly created configuration.
     *
     * @throws \DomainException When the project or feature does not exist,
     *                          the feature is not selectable, or the feature
     *                          is already selected.
     * @throws \InvalidArgumentException When an identifier or position
     *                                   is invalid.
     */
    public function selectFeature(string $projectId, string $featureDefinitionId, int $position = 0): ProjectFeatureConfiguration {

        $this->projectValidator->assertExists($projectId);

        $feature = $this->getSelectableFeature($featureDefinitionId);

        $existing = $this->configurationRepository->findByProjectAndFeature($projectId, $featureDefinitionId);

        if ($existing !== null) {
            throw new \DomainException('This feature is already selected for the project.');
        }

        $configuration = new ProjectFeatureConfiguration($projectId, $featureDefinitionId, $feature->getConfigurationSchemaVersion(), $position);

        $this->configurationRepository->save($configuration);

        return $configuration;
    }

    /**
     * Removes a selected feature from a project.
     *
     * The project identifier is checked against the aggregate to prevent
     * a caller from removing a configuration belonging to another project.
     *
     * @param string $projectId Project UUID.
     * @param string $configurationId Feature configuration UUID.
     *
     * @throws \DomainException When the project or configuration does
     *                          not exist, or ownership does not match.
     */
    public function removeFeature(string $projectId, string $configurationId): void {

        $this->projectValidator->assertExists($projectId);

        $configuration = $this->configurationRepository->findById($configurationId);

        if ($configuration === null) {
            throw new \DomainException('The feature configuration does not exist.');
        }

        if ($configuration->getProjectId() !== $projectId) {
            throw new \DomainException('The feature configuration does not belong to this project.');
        }

        $this->configurationRepository->remove($configuration);
    }

    /**
     * Returns the selectable FeatureCatalog definition.
     *
     * @throws \DomainException When the feature does not exist or is not
     *                          selectable for new project configurations.
     */
    private function getSelectableFeature(string $featureDefinitionId): FeatureDefinition
    {
        $feature = $this->featureRepository->findById($featureDefinitionId);

        if ($feature === null) {
            throw new \DomainException('The requested feature definition does not exist.');
        }

        if (!$feature->isSelectable()) {
            throw new \DomainException('The requested feature is not selectable.');
        }

        return $feature;
    }
}
