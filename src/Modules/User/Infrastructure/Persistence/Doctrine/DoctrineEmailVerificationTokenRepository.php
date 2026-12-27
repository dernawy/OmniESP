<?php

declare(strict_types=1);

namespace App\Modules\User\Infrastructure\Persistence\Doctrine;

use App\Modules\User\Domain\Entity\EmailVerificationToken;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Repository\EmailVerificationTokenRepositoryInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use LogicException;

final class DoctrineEmailVerificationTokenRepository implements EmailVerificationTokenRepositoryInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function findByTokenHash(string $tokenHash): ?EmailVerificationToken
    {
        return $this->entityManager
            ->getRepository(EmailVerificationToken::class)
            ->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function findUsableByUser(User $user): array
    {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('token')
            ->from(EmailVerificationToken::class, 'token')
            ->where('token.user = :user')
            ->andWhere('token.usedAt IS NULL')
            ->andWhere('token.invalidatedAt IS NULL')
            ->andWhere('token.expiresAt > :now')
            ->setParameter('user', $user)
            ->setParameter('now', new \DateTimeImmutable())
            ->orderBy('token.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByTokenHashForUpdate(string $tokenHash): ?EmailVerificationToken
    {
        $connection = $this->entityManager->getConnection();

        if (!$connection->isTransactionActive()) {
            throw new LogicException(
                'A transaction is required to lock an email verification token.'
            );
        }

        return $this->entityManager
            ->getRepository(EmailVerificationToken::class)
            ->createQueryBuilder('token')
            ->where('token.tokenHash = :hash')
            ->setParameter('hash', $tokenHash)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    /**
     * Persists a verification token and synchronizes it with the database.
     *
     * The flush participates in any existing transaction. It does not commit
     * or roll back the transaction owned by the calling application service.
     *
     * @param EmailVerificationToken $token Token to persist.
     */
    public function save(EmailVerificationToken $token): void
    {
        $this->entityManager->persist($token);
        $this->entityManager->flush();
    }

    public function saveMany(array $tokens): void
    {
        foreach ($tokens as $token) {
            $this->entityManager->persist($token);
        }

        $this->entityManager->flush();
    }
}
