<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Project\Domain\Entity\ProjectMember;
use App\Modules\Project\Domain\Enum\ProjectMemberStatus;
use App\Modules\Project\Domain\Repository\ProjectMemberRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Doctrine implementation of the project membership repository.
 *
 * Memberships are queried through their Project association. User references
 * remain scalar UUIDs and are not mapped to User module entities.
 */
final readonly class DoctrineProjectMemberRepository implements ProjectMemberRepositoryInterface
{
    /**
     * Creates the repository.
     *
     * @param EntityManagerInterface $entityManager Doctrine entity manager.
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function findById(string $id): ?ProjectMember
    {
        $membership = $this->entityManager->find(ProjectMember::class, $id);

        return $membership instanceof ProjectMember ? $membership : null;
    }

    /**
     * {@inheritDoc}
     */
    public function findByProjectAndUser(
        string $projectId,
        string $userId,
    ): ?ProjectMember {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('membership')
            ->from(ProjectMember::class, 'membership')
            ->where('IDENTITY(membership.project) = :projectId')
            ->andWhere('membership.userId = :userId')
            ->setParameter('projectId', $projectId)
            ->setParameter('userId', strtolower(trim($userId)))
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * {@inheritDoc}
     */
    public function findByProject(string $projectId): array
    {
        /** @var list<ProjectMember> $memberships */
        $memberships = $this->entityManager
            ->createQueryBuilder()
            ->select('membership')
            ->from(ProjectMember::class, 'membership')
            ->where('IDENTITY(membership.project) = :projectId')
            ->setParameter('projectId', $projectId)
            ->orderBy('membership.createdAt', 'ASC')
            ->getQuery()
            ->getResult();

        return $memberships;
    }

    /**
     * {@inheritDoc}
     */
    public function findActiveByUser(string $userId): array
    {
        /** @var list<ProjectMember> $memberships */
        $memberships = $this->entityManager
            ->createQueryBuilder()
            ->select('membership')
            ->from(ProjectMember::class, 'membership')
            ->where('membership.userId = :userId')
            ->andWhere('membership.status = :status')
            ->setParameter('userId', strtolower(trim($userId)))
            ->setParameter('status', ProjectMemberStatus::ACTIVE)
            ->orderBy('membership.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $memberships;
    }

    /**
     * {@inheritDoc}
     */
    public function save(ProjectMember $membership): void
    {
        $this->entityManager->persist($membership);
        $this->entityManager->flush();
    }

    /**
     * {@inheritDoc}
     */
    public function remove(ProjectMember $membership): void
    {
        $this->entityManager->remove($membership);
        $this->entityManager->flush();
    }
}
