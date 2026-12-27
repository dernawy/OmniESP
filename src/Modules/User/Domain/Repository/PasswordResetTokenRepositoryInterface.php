<?php

declare(strict_types=1);

namespace App\Modules\User\Domain\Repository;

use App\Modules\User\Domain\Entity\PasswordResetToken;
use App\Modules\User\Domain\Entity\User;

/**
 * Defines persistence operations for password-reset tokens.
 *
 * The domain and application layers depend on this interface
 * instead of depending directly on Doctrine.
 */
interface PasswordResetTokenRepositoryInterface
{
    /**
     * Finds a password-reset token using its SHA-256 hash.
     *
     * @param string $tokenHash SHA-256 hexadecimal token hash.
     */
    public function findByTokenHash(string $tokenHash): ?PasswordResetToken;

    /**
     * Finds all currently usable reset tokens belonging to a user.
     *
     * @param User $user Account whose tokens must be retrieved.
     *
     * @return PasswordResetToken[]
     */
    public function findUsableByUser(User $user): array;

    /**
     * Finds a token by its hash and locks its database row.
     *
     * This operation must be performed inside an active transaction.
     *
     * @param string $tokenHash SHA-256 hexadecimal token hash.
     */
    public function findByTokenHashForUpdate(string $tokenHash): ?PasswordResetToken;

    /**
     * Persists a password-reset token.
     *
     * @param PasswordResetToken $token Token to persist.
     */
    public function save(PasswordResetToken $token): void;

    /**
     * Persists several password-reset tokens together.
     *
     * @param PasswordResetToken[] $tokens Tokens to persist.
     */
    public function saveMany(array $tokens): void;
}
