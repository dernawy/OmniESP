<?php

declare(strict_types=1);

namespace App\Modules\User\Domain\Repository;

use App\Modules\User\Domain\Entity\EmailVerificationToken;
use App\Modules\User\Domain\Entity\User;
use DateTimeImmutable;

/**
 * Defines the persistence contract for email verification tokens.
 *
 * The User module's application services use this interface without
 * depending directly on Doctrine or another persistence technology.
 *
 * Security responsibilities:
 * - Only hashed verification tokens are stored and searched.
 * - Expired, used and invalidated tokens are not returned as usable.
 * - Token lifecycle operations are delegated to the token entity.
 */
interface EmailVerificationTokenRepositoryInterface
{
    /**
     * Finds a verification token using its SHA-256 hash.
     *
     * The original verification token must never be passed to this method.
     *
     * @param string $tokenHash SHA-256 hexadecimal hash of the token.
     *
     * @return EmailVerificationToken|null The matching token, or null.
     */
    public function findByTokenHash(string $tokenHash): ?EmailVerificationToken;

    /**
     * Retrieves all currently usable verification tokens belonging to a user.
     *
     * A token is usable when it has not expired, has not been consumed
     * and has not been invalidated.
     *
     * @param User $user The account whose tokens must be retrieved.
     *
     * @return EmailVerificationToken[] List of usable tokens, newest first.
     */
    public function findUsableByUser(User $user): array;

    /**
     * Persists a verification token.
     *
     * @param EmailVerificationToken $token Token to persist.
     */
    public function save(EmailVerificationToken $token): void;

    /**
     * Persists changes to multiple verification tokens.
     *
     * This is useful when invalidating previously issued tokens before
     * saving a replacement token.
     *
     * @param EmailVerificationToken[] $tokens Tokens to persist.
     */
    public function saveMany(array $tokens): void;

    /**
     * Finds a verification token and locks its database row for exclusive access.
     *
     * This method must be called inside an active database transaction.
     * The lock prevents concurrent requests from consuming the same token.
     *
     * @param string $tokenHash SHA-256 hexadecimal hash of the original token.
     *
     * @return EmailVerificationToken|null The matching token, or null.
     */
    public function findByTokenHashForUpdate(string $tokenHash): ?EmailVerificationToken;
}
