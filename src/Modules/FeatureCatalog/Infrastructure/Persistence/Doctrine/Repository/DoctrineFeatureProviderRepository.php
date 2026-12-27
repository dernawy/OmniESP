<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureProvider;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureProviderRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the feature provider repository.
 *
 * @extends ServiceEntityRepository<FeatureProvider>
 */
final class DoctrineFeatureProviderRepository extends ServiceEntityRepository implements FeatureProviderRepositoryInterface
{
    /**
     * Initializes the Doctrine repository for FeatureProvider.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FeatureProvider::class);
    }

    /**
     * {@inheritdoc}
     */
    public function findById(string $id): ?FeatureProvider
    {
        return $this->find($id);
    }

    /**
     * {@inheritdoc}
     */
    public function findByFeatureAndCode(FeatureDefinition $feature, string $code): ?FeatureProvider {

        return $this->findOneBy(['featureDefinition' => $feature, 'code' => strtoupper(trim($code)),]);
    }

    /**
     * {@inheritdoc}
     */
    public function findByFeature(FeatureDefinition $feature): array
    {
        /** @var list<FeatureProvider> $providers */
        $providers = $this->findBy(['featureDefinition' => $feature], ['name' => 'ASC']);

        return $providers;
    }

    /**
     * {@inheritdoc}
     */
    public function findByFeatureAndPlatform(FeatureDefinition $feature, string $platformCode): array {

        /** @var list<FeatureProvider> $providers */
        $providers = $this->findBy(['featureDefinition' => $feature, 'platformCode' => strtoupper(trim($platformCode)),], ['name' => 'ASC']);

        return $providers;
    }

    /**
     * {@inheritdoc}
     */
    public function save(FeatureProvider $provider): void
    {
        $this->getEntityManager()->persist($provider);
        $this->getEntityManager()->flush();
    }

    /**
     * {@inheritdoc}
     */
    public function remove(FeatureProvider $provider): void
    {
        $this->getEntityManager()->remove($provider);
        $this->getEntityManager()->flush();
    }
}
