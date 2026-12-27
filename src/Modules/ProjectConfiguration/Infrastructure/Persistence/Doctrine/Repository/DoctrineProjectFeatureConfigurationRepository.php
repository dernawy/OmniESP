<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\ProjectConfiguration\Domain\Entity\ProjectFeatureConfiguration;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectFeatureConfigurationRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the project feature configuration repository.
 *
 * This repository handles persistence and retrieval of project-specific
 * feature configurations. It does not manage feature definitions, projects,
 * devices, or other modules' entities.
 *
 * Project and feature references remain identifiers to preserve module
 * boundaries.
 *
 * @extends ServiceEntityRepository<ProjectFeatureConfiguration>
 */
final class DoctrineProjectFeatureConfigurationRepository extends ServiceEntityRepository implements ProjectFeatureConfigurationRepositoryInterface
{
    /**
     * Initializes the repository for ProjectFeatureConfiguration entities.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectFeatureConfiguration::class);
    }

    /**
     * Finds a configuration by its unique identifier.
     */
    public function findById(string $id): ?ProjectFeatureConfiguration
    {
        return $this->find($id);
    }

    /**
     * Finds a project's configuration for a specific feature.
     *
     * The database unique constraint on project_id and feature_definition_id
     * ensures that at most one matching configuration can exist.
     */
    public function findByProjectAndFeature(string $projectId, string $featureDefinitionId,): ?ProjectFeatureConfiguration {

        return $this->findOneBy(['projectId' => $projectId, 'featureDefinitionId' => $featureDefinitionId,]);
    }

    /**
     * Returns all feature configurations belonging to a project.
     *
     * Configurations are ordered by their configured position, followed by
     * creation time to provide deterministic ordering when positions match.
     *
     * @return list<ProjectFeatureConfiguration>
     */
    public function findByProject(string $projectId): array
    {
        /** @var list<ProjectFeatureConfiguration> $configurations */
        $configurations = $this->findBy(['projectId' => $projectId], ['position' => 'ASC', 'createdAt' => 'ASC',],);

        return $configurations;
    }

    /**
     * Persists a project feature configuration and its configured children.
     *
     * Child entities are persisted through the aggregate's cascade-persist
     * mapping. The aggregate root remains the entry point for persistence.
     */
    public function save(ProjectFeatureConfiguration $configuration): void
    {
        $this->getEntityManager()->persist($configuration);
        $this->getEntityManager()->flush();
    }

    /**
     * Removes a project feature configuration.
     *
     * Child parameter values and device assignments are removed through
     * the aggregate's orphan-removal mapping.
     */
    public function remove(ProjectFeatureConfiguration $configuration): void
    {
        $this->getEntityManager()->remove($configuration);
        $this->getEntityManager()->flush();
    }
}
