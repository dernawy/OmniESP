<?php

declare(strict_types=1);

namespace App\Modules\PlatformCatalog\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\PlatformCatalog\Domain\Entity\PlatformDefinition;
use App\Modules\PlatformCatalog\Domain\Enum\PlatformStatus;
use App\Modules\PlatformCatalog\Domain\Repository\PlatformDefinitionRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\OptimisticLockException;

final readonly class DoctrinePlatformDefinitionRepository implements PlatformDefinitionRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    /**
     * @throws OptimisticLockException
     * @throws ORMException
     */
    public function findById(string $id): ?PlatformDefinition
    {
        $platform = $this->entityManager->find(PlatformDefinition::class, $id,);

        return $platform instanceof PlatformDefinition ? $platform : null;
    }

    public function findByCode(string $code): ?PlatformDefinition
    {
        $code = strtoupper(trim($code));

        $platform = $this->entityManager
            ->getRepository(PlatformDefinition::class)
            ->findOneBy(['code' => $code]);

        return $platform instanceof PlatformDefinition ? $platform : null;
    }

    /**
     * @return list<PlatformDefinition>
     */
    public function findAll(): array
    {
        return $this->entityManager
            ->getRepository(PlatformDefinition::class)
            ->findBy([], ['name' => 'ASC', 'code' => 'ASC']);
    }

    /**
     * @return list<PlatformDefinition>
     */
    public function findAllActive(): array
    {
        return $this->entityManager
            ->getRepository(PlatformDefinition::class)
            ->findBy(['status' => PlatformStatus::ACTIVE], ['name' => 'ASC', 'code' => 'ASC'],);
    }

    public function save(PlatformDefinition $platform): void
    {
        $this->entityManager->persist($platform);
        $this->entityManager->flush();
    }

    public function remove(PlatformDefinition $platform): void
    {
        $this->entityManager->remove($platform);
        $this->entityManager->flush();
    }
}
