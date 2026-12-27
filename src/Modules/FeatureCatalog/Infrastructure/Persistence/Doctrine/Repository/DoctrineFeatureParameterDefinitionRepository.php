<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureParameterDefinition;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the feature parameter definition repository.
 *
 * @extends ServiceEntityRepository<FeatureParameterDefinition>
 */
final class DoctrineFeatureParameterDefinitionRepository extends ServiceEntityRepository implements FeatureParameterDefinitionRepositoryInterface
{
    /**
     * Initializes the Doctrine repository for feature parameter definitions.
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FeatureParameterDefinition::class);
    }

    /**
     * {@inheritdoc}
     */
    public function findById(string $id): ?FeatureParameterDefinition
    {
        return $this->find($id);
    }

    /**
     * {@inheritdoc}
     */
    /**
     * {@inheritdoc}
     */
    public function findByFeatureAndCode(FeatureDefinition $feature, string $code,): ?FeatureParameterDefinition {
        return $this->findOneBy(['feature' => $feature, 'code' => strtoupper(trim($code)),]);
    }

    /**
     * {@inheritdoc}
     *
     * @return list<FeatureParameterDefinition>
     */
    public function findByFeature(FeatureDefinition $feature): array
    {
        /** @var list<FeatureParameterDefinition> $parameters */
        $parameters = $this->findBy(['feature' => $feature], ['position' => 'ASC', 'name' => 'ASC',],);

        return $parameters;
    }

    /**
     * {@inheritdoc}
     */
    public function save(FeatureParameterDefinition $parameter): void
    {
        $this->getEntityManager()->persist($parameter);
        $this->getEntityManager()->flush();
    }

    /**
     * {@inheritdoc}
     */
    public function remove(FeatureParameterDefinition $parameter): void
    {
        $this->getEntityManager()->remove($parameter);
        $this->getEntityManager()->flush();
    }
}
