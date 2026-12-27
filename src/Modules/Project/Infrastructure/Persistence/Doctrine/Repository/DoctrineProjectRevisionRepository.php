<?php


declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Repository\ProjectRevisionRepositoryInterface;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Doctrine implementation of the project revision repository.
 *
 * Published revisions are historical records. This repository provides
 * read operations and persistence without exposing mutation operations
 * for existing revision data.
 */
final readonly class DoctrineProjectRevisionRepository implements ProjectRevisionRepositoryInterface
{
    /**
     * Initializes the repository.
     *
     * @param EntityManagerInterface $entityManager Doctrine entity manager.
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Finds a published revision by its identifier.
     *
     * @param string $id Revision UUID.
     *
     * @return ProjectRevision|null The revision, or null if not found.
     */
    public function findById(string $id): ?ProjectRevision
    {
        return $this->entityManager->find(ProjectRevision::class, $id);
    }

    /**
     * Finds a specific revision number belonging to a project.
     *
     * @param string $projectId Project UUID.
     * @param int $revisionNumber Sequential revision number.
     *
     * @return ProjectRevision|null The matching revision, or null.
     */
    public function findByProjectAndNumber(
        string $projectId,
        int $revisionNumber,
    ): ?ProjectRevision {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('revision')
            ->from(ProjectRevision::class, 'revision')
            ->where('revision.projectId = :projectId')
            ->andWhere('revision.revisionNumber = :revisionNumber')
            ->setParameter('projectId', $projectId)
            ->setParameter('revisionNumber', $revisionNumber)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Finds the latest published revision of a project.
     *
     * @param string $projectId Project UUID.
     *
     * @return ProjectRevision|null Latest revision, or null if none exists.
     */
    public function findLatestByProject(string $projectId): ?ProjectRevision
    {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('revision')
            ->from(ProjectRevision::class, 'revision')
            ->where('revision.projectId = :projectId')
            ->setParameter('projectId', $projectId)
            ->orderBy('revision.revisionNumber', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Returns a paginated revision history for a project.
     *
     * Results are ordered from newest to oldest.
     *
     * @param string $projectId Project UUID.
     * @param int $limit Maximum number of revisions.
     * @param int $offset Number of revisions to skip.
     *
     * @return list<ProjectRevision>
     */
    public function findByProject(
        string $projectId,
        int $limit = 50,
        int $offset = 0,
    ): array {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('revision')
            ->from(ProjectRevision::class, 'revision')
            ->where('revision.projectId = :projectId')
            ->setParameter('projectId', $projectId)
            ->orderBy('revision.revisionNumber', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Calculates the next revision number for a project.
     *
     * This is a convenience calculation, not a concurrency guarantee.
     * The database unique constraint on project_id and revision_number
     * remains essential to prevent duplicate revision numbers.
     *
     * Publication must execute inside a transaction and handle a
     * uniqueness conflict if concurrent publication is attempted.
     *
     * @param string $projectId Project UUID.
     *
     * @return int Next sequential revision number.
     * @throws Exception
     */
    public function getNextRevisionNumber(string $projectId): int
    {
        $maximum = $this->entityManager
            ->getConnection()
            ->fetchOne(
                'SELECT MAX(revision_number)
                 FROM project_revisions
                 WHERE project_id = :projectId',
                ['projectId' => $projectId],
            );

        return ((int) $maximum) + 1;
    }

    /**
     * Persists a published revision.
     *
     * @param ProjectRevision $revision Published revision.
     */
    public function save(ProjectRevision $revision): void
    {
        $this->entityManager->persist($revision);
        $this->entityManager->flush();
    }
}
