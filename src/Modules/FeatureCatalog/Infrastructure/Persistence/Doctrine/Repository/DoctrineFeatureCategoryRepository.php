<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureCategoryRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the feature category repository.
 *
 * Provides category lookup and persistence operations.
 *
 * @extends ServiceEntityRepository<FeatureCategory>
 */
final class DoctrineFeatureCategoryRepository extends ServiceEntityRepository implements FeatureCategoryRepositoryInterface
{
    /**
     * Initializes the Doctrine repository for FeatureCategory.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FeatureCategory::class);
    }

    /**
     * {@inheritdoc}
     */
    public function findById(string $id): ?FeatureCategory
    {
        return $this->find($id);
    }

    /**
     * {@inheritdoc}
     */
    public function findByCode(string $code): ?FeatureCategory
    {
        return $this->findOneBy(['code' => strtoupper(trim($code)),]);
    }

    /**
     * {@inheritdoc}
     */
    public function findAllOrdered(): array
    {
        /** @var list<FeatureCategory> $categories */
        $categories = $this->findBy([], ['position' => 'ASC', 'name' => 'ASC',]);

        return $categories;
    }

    /**
     * {@inheritdoc}
     */
    public function save(FeatureCategory $category): void
    {
        $this->getEntityManager()->persist($category);
        $this->getEntityManager()->flush();
    }

    /**
     * {@inheritdoc}
     */
    public function remove(FeatureCategory $category): void
    {
        $this->getEntityManager()->remove($category);
        $this->getEntityManager()->flush();
    }
}
