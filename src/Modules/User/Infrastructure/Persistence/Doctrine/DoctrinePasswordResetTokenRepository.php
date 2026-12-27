<?php

declare(strict_types=1);

namespace App\Modules\User\Infrastructure\Persistence\Doctrine;

use App\Modules\User\Domain\Entity\PasswordResetToken;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Repository\PasswordResetTokenRepositoryInterface;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

use LogicException;

final class DoctrinePasswordResetTokenRepository implements PasswordResetTokenRepositoryInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager,) {
    }

    public function findByTokenHash(string $tokenHash): ?PasswordResetToken
    {
        return $this->entityManager->getRepository(PasswordResetToken::class)->findOneBy(['tokenHash' => $tokenHash]);
    }

    public function findUsableByUser(User $user): array
    {
        return $this->entityManager
            ->createQueryBuilder()
            ->select('token')
            ->from(PasswordResetToken::class, 'token')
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

    public function findByTokenHashForUpdate(string $tokenHash): ?PasswordResetToken
    {
        $connection = $this->entityManager->getConnection();

        if (!$connection->isTransactionActive()) {
            throw new LogicException('A transaction is required to lock an email verification token.');
        }

        return $this->entityManager
            ->getRepository(PasswordResetToken::class)
            ->createQueryBuilder('token')
            ->where('token.tokenHash = :hash')
            ->setParameter('hash', $tokenHash)
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    public function save(PasswordResetToken $token): void
    {
        $this->entityManager->persist($token);
    }

    public function saveMany(array $tokens): void
    {
        foreach ($tokens as $token) {
            $this->entityManager->persist($token);
        }

        $this->entityManager->flush();
    }
}
