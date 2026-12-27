<?php

declare(strict_types=1);

namespace App\Modules\ProjectType\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\ProjectType\Domain\Entity\ProjectType;
use App\Modules\ProjectType\Domain\Enum\ProjectTypeStatus;
use App\Modules\ProjectType\Domain\Repository\ProjectTypeRepositoryInterface;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeCode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Doctrine implementation of the project type catalog repository.
 */
final readonly class DoctrineProjectTypeRepository implements ProjectTypeRepositoryInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Finds a project type by its UUID.
     */
    public function findById(string $id): ?ProjectType
    {
        $projectType = $this->entityManager->find(ProjectType::class, $id);

        return $projectType instanceof ProjectType ? $projectType : null;
    }

    /**
     * Finds a project type by its unique code.
     */
    public function findByCode(ProjectTypeCode $code): ?ProjectType
    {
        $projectType = $this->entityManager
            ->getRepository(ProjectType::class)
            ->findOneBy(['code' => $code->getValue()]);

        return $projectType instanceof ProjectType ? $projectType : null;
    }

    /**
     * Returns all project types ordered alphabetically by name.
     *
     * @return list<ProjectType>
     */
    public function findAllOrdered(): array
    {
        return $this->entityManager
            ->getRepository(ProjectType::class)
            ->findBy([], ['name' => 'ASC']);
    }

    /**
     * Returns only project types that can currently be selected.
     *
     * @return list<ProjectType>
     */
    public function findAllSelectable(): array
    {
        return $this->entityManager
            ->getRepository(ProjectType::class)
            ->findBy(
                ['status' => ProjectTypeStatus::ACTIVE],
                ['name' => 'ASC']
            );
    }

    /**
     * Persists a project type.
     */
    public function save(ProjectType $projectType): void
    {
        $this->entityManager->persist($projectType);
        $this->entityManager->flush();
    }

    /**
     * Removes a project type from the catalog.
     */
    public function remove(ProjectType $projectType): void
    {
        $this->entityManager->remove($projectType);
        $this->entityManager->flush();
    }
}
