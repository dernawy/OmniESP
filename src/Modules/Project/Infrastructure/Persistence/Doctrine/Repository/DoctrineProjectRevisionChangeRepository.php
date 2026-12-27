<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Project\Domain\Entity\ProjectRevisionChange;
use App\Modules\Project\Domain\Repository\ProjectRevisionChangeRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Doctrine implementation of the project revision change repository.
 *
 * Change records provide the historical audit trail associated with
 * published revisions. Existing change records are not updated or removed
 * through this repository.
 */
final readonly class DoctrineProjectRevisionChangeRepository implements ProjectRevisionChangeRepositoryInterface
{
    /**
     * Initializes the repository.
     *
     * @param EntityManagerInterface $entityManager Doctrine entity manager.
     */
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    /**
     * Retrieves all change records associated with a revision.
     *
     * Results are ordered chronologically.
     *
     * @param string $revisionId Revision UUID.
     *
     * @return list<ProjectRevisionChange>
     */
    public function findByRevisionId(string $revisionId): array
    {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('changeRecord')
            ->from(ProjectRevisionChange::class, 'changeRecord')
            ->where('changeRecord.revisionId = :revisionId')
            ->setParameter('revisionId', $revisionId)
            ->orderBy('changeRecord.occurredAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Persists a revision change record.
     *
     * @param ProjectRevisionChange $change Change record.
     */
    public function save(ProjectRevisionChange $change): void
    {
        $this->entityManager->persist($change);
        $this->entityManager->flush();
    }

    /**
     * Persists multiple revision change records in one flush.
     *
     * This is more efficient than flushing separately for every change.
     *
     * @param list<ProjectRevisionChange> $changes Change records to persist.
     *
     * @throws \InvalidArgumentException If an element is not a revision change.
     */
    public function saveMany(array $changes): void
    {
        foreach ($changes as $change) {
            if (!$change instanceof ProjectRevisionChange) {
                throw new \InvalidArgumentException('Every element must be an instance of ProjectRevisionChange.');
            }

            $this->entityManager->persist($change);
        }

        if ($changes !== []) {
            $this->entityManager->flush();
        }
    }
}
