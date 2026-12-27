<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the feature definition repository.
 *
 * @extends ServiceEntityRepository<FeatureDefinition>
 */
final class DoctrineFeatureDefinitionRepository extends ServiceEntityRepository implements FeatureDefinitionRepositoryInterface
{
    /**
     * Initializes the Doctrine repository for FeatureDefinition.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FeatureDefinition::class);
    }

    /**
     * {@inheritdoc}
     */
    public function findById(string $id): ?FeatureDefinition
    {
        return $this->find($id);
    }

    /**
     * {@inheritdoc}
     */
    public function findByCode(string $code): ?FeatureDefinition
    {
        return $this->findOneBy(['code' => strtoupper(trim($code)),]);
    }

    /**
     * {@inheritdoc}
     */
    public function findByCategory(FeatureCategory $category): array
    {
        /** @var list<FeatureDefinition> $features */
        $features = $this->findBy(['category' => $category], ['name' => 'ASC']);

        return $features;
    }

    /**
     * {@inheritdoc}
     */
    public function findAllOrdered(): array
    {
        /** @var list<FeatureDefinition> $features */
        $features = $this->findBy([], ['name' => 'ASC',]);

        return $features;
    }

    /**
     * {@inheritdoc}
     */
    public function save(FeatureDefinition $feature): void
    {
        $this->getEntityManager()->persist($feature);
        $this->getEntityManager()->flush();
    }

    /**
     * {@inheritdoc}
     */
    public function remove(FeatureDefinition $feature): void
    {
        $this->getEntityManager()->remove($feature);
        $this->getEntityManager()->flush();
    }
}
