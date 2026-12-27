<?php

declare(strict_types=1);

namespace App\Modules\Library\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Library\Domain\Entity\ProjectLibrarySelection;
use App\Modules\Library\Domain\Repository\ProjectLibrarySelectionRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineProjectLibrarySelectionRepository implements ProjectLibrarySelectionRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    public function save(ProjectLibrarySelection $selection): void
    {
        $this->entityManager->persist($selection);
        $this->entityManager->flush();
    }

    public function findByProjectAndLibrary(string $projectId, string $libraryId,): ?ProjectLibrarySelection {

        $result = $this->entityManager
            ->createQueryBuilder()
            ->select('selection')
            ->from(ProjectLibrarySelection::class, 'selection')
            ->where('selection.projectId = :projectId')
            ->andWhere('selection.libraryId = :libraryId')
            ->setParameter('projectId', strtolower(trim($projectId)))
            ->setParameter('libraryId', strtolower(trim($libraryId)))
            ->getQuery()
            ->getOneOrNullResult();

        return $result instanceof ProjectLibrarySelection ? $result : null;
    }

    public function findByProjectId(string $projectId): array
    {
        $result = $this->entityManager
            ->createQueryBuilder()
            ->select('selection')
            ->from(ProjectLibrarySelection::class, 'selection')
            ->where('selection.projectId = :projectId')
            ->setParameter('projectId', strtolower(trim($projectId)))
            ->orderBy('selection.libraryId', 'ASC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($result, static fn (mixed $selection): bool => $selection instanceof ProjectLibrarySelection,));
    }

    public function remove(ProjectLibrarySelection $selection): void
    {
        $this->entityManager->remove($selection);
        $this->entityManager->flush();
    }
}
