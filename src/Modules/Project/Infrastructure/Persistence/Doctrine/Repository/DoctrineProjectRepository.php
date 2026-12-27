<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;

/**
 * Doctrine implementation of the project repository.
 *
 * This repository handles persistence and retrieval of Project aggregates.
 * It deliberately does not implement business rules or cross-module
 * ownership validation; those responsibilities belong to the application
 * layer and its integration contracts.
 */
final readonly class DoctrineProjectRepository implements ProjectRepositoryInterface
{
    /**
     * Initializes the repository.
     *
     * @param EntityManagerInterface $entityManager Doctrine entity manager.
     */
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    /**
     * Finds a project by its identifier.
     *
     * @param string $id Project UUID.
     *
     * @return Project|null The project, or null if it does not exist.
     */
    public function findById(string $id): ?Project
    {
        return $this->entityManager->find(Project::class, $id);
    }

    public function findByIdForUpdate(string $id): ?Project
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) throw new \LogicException('A transaction is required to lock a project.');
        $project = $this->entityManager->find(Project::class, $id, LockMode::PESSIMISTIC_WRITE);
        return $project instanceof Project ? $project : null;
    }

    public function countByOwnerId(string $ownerId): int
    {
        return (int) $this->entityManager->createQueryBuilder()->select('COUNT(project.id)')
            ->from(Project::class, 'project')->where('project.ownerId = :ownerId')
            ->setParameter('ownerId', $ownerId)->getQuery()->getSingleScalarResult();
    }

    /**
     * Returns all projects owned by the specified user.
     *
     * Results are ordered by most recently updated first.
     *
     * @param string $ownerId User UUID.
     *
     * @return list<Project>
     */
    public function findByOwnerId(string $ownerId): array
    {
        $result = $this->entityManager
            ->createQueryBuilder()
            ->select('project')
            ->from(Project::class, 'project')
            ->where('project.ownerId = :ownerId')
            ->setParameter('ownerId', $ownerId)
            ->orderBy('project.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function findAllOrderedByUpdatedAt(int $limit = 50, int $offset = 0): array {

        if ($limit < 1 || $limit > 200) {

            throw new \InvalidArgumentException('The project listing limit must be between 1 and 200.');
        }

        if ($offset < 0) {
            throw new \InvalidArgumentException('The project listing offset cannot be negative.');
        }

        return $this->entityManager
            ->createQueryBuilder()
            ->select('project')
            ->from(Project::class, 'project')
            ->orderBy('project.updatedAt', 'DESC')
            ->addOrderBy('project.id', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    /**
     * Persists a project.
     *
     * The entity manager tracks the aggregate and flushes the changes
     * to the database.
     *
     * @param Project $project Project aggregate.
     */
    public function save(Project $project): void
    {
        $this->entityManager->persist($project);
        $this->entityManager->flush();
    }

    /**
     * Removes a project from persistence.
     *
     * Project deletion policy and authorization must be enforced by
     * the application layer before this method is called.
     *
     * @param Project $project Project aggregate to remove.
     */
    public function remove(Project $project): void
    {
        $this->entityManager->remove($project);
        $this->entityManager->flush();
    }
}
