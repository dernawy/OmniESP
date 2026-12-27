<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\Project\Domain\Entity\ProjectInvitation;
use App\Modules\Project\Domain\Repository\ProjectInvitationRepositoryInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineProjectInvitationRepository implements ProjectInvitationRepositoryInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    public function findById(string $id): ?ProjectInvitation
    {
        return $this->entityManager->find(ProjectInvitation::class, $id);
    }

    public function findByTokenHash(string $tokenHash): ?ProjectInvitation
    {
        return $this->entityManager
            ->getRepository(ProjectInvitation::class)
            ->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function findByTokenHashForUpdate(string $tokenHash): ?ProjectInvitation
    {
        if (!$this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('A transaction must be active before locking an invitation.');
        }

        return $this->entityManager
            ->createQueryBuilder()
            ->select('invitation')
            ->from(ProjectInvitation::class, 'invitation')
            ->where('invitation.tokenHash = :tokenHash')
            ->setParameter('tokenHash', $tokenHash)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function findPendingByProjectAndEmail(string $projectId, string $email): ?ProjectInvitation {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('invitation')
            ->from(ProjectInvitation::class, 'invitation')
            ->where('IDENTITY(invitation.project) = :projectId')
            ->andWhere('invitation.email = :email')
            ->andWhere('invitation.status = :status')
            ->setParameter('projectId', $projectId)
            ->setParameter('email', mb_strtolower(trim($email)))
            ->setParameter('status', 'pending')
            ->orderBy('invitation.createdAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function findByProject(string $projectId): array
    {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('invitation')
            ->from(ProjectInvitation::class, 'invitation')
            ->where('IDENTITY(invitation.project) = :projectId')
            ->setParameter('projectId', $projectId)
            ->orderBy('invitation.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function save(ProjectInvitation $invitation): void
    {
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();
    }
}
