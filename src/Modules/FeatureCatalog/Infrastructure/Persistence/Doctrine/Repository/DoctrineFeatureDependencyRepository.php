<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDependency;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDependencyRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the feature dependency repository.
 *
 * @extends ServiceEntityRepository<FeatureDependency>
 */
final class DoctrineFeatureDependencyRepository extends ServiceEntityRepository implements FeatureDependencyRepositoryInterface
{
    /**
     * Initializes the Doctrine repository for FeatureDependency.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FeatureDependency::class);
    }

    /**
     * {@inheritdoc}
     */
    public function findById(string $id): ?FeatureDependency
    {
        return $this->find($id);
    }

    /**
     * {@inheritdoc}
     */
    public function findBetweenFeatures(FeatureDefinition $source, FeatureDefinition $target): ?FeatureDependency {

        return $this->findOneBy(['sourceFeature' => $source, 'targetFeature' => $target,]);
    }

    /**
     * {@inheritdoc}
     */
    public function findBySourceFeature(FeatureDefinition $feature): array
    {
        /** @var list<FeatureDependency> $dependencies */
        $dependencies = $this->findBy(['sourceFeature' => $feature], ['type' => 'ASC']);

        return $dependencies;
    }

    /**
     * {@inheritdoc}
     */
    public function findByTargetFeature(FeatureDefinition $feature): array
    {
        /** @var list<FeatureDependency> $dependencies */
        $dependencies = $this->findBy(['targetFeature' => $feature], ['type' => 'ASC']);

        return $dependencies;
    }

    /**
     * {@inheritdoc}
     */
    public function findAllOrdered(): array
    {
        /** @var list<FeatureDependency> $dependencies */
        $dependencies = $this->findBy([], ['type' => 'ASC', 'createdAt' => 'ASC',]);

        return $dependencies;
    }

    /**
     * {@inheritdoc}
     */
    public function save(FeatureDependency $dependency): void
    {
        $this->getEntityManager()->persist($dependency);
        $this->getEntityManager()->flush();
    }

    /**
     * {@inheritdoc}
     */
    public function remove(FeatureDependency $dependency): void
    {
        $this->getEntityManager()->remove($dependency);
        $this->getEntityManager()->flush();
    }
}
