<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Repository;

use App\Modules\ProjectConfiguration\Domain\Entity\ProjectFeatureConfiguration;

/**
 * Defines persistence operations for project feature configurations.
 *
 * The repository persists the aggregate root. Parameter values and device
 * assignments are managed through the aggregate's Doctrine relationships.
 */
interface ProjectFeatureConfigurationRepositoryInterface
{
    /**
     * Finds a configuration by its UUID.
     */
    public function findById(string $id): ?ProjectFeatureConfiguration;

    /**
     * Finds a feature configuration selected for a particular project.
     */
    public function findByProjectAndFeature(string $projectId, string $featureDefinitionId): ?ProjectFeatureConfiguration;

    /**
     * Returns all feature configurations belonging to a project.
     *
     * @return list<ProjectFeatureConfiguration>
     */
    public function findByProject(string $projectId): array;

    /**
     * Persists a feature configuration aggregate.
     */
    public function save(ProjectFeatureConfiguration $configuration): void;

    /**
     * Removes a feature configuration aggregate.
     */
    public function remove(ProjectFeatureConfiguration $configuration): void;
}
