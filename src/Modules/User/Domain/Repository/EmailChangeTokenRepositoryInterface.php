<?php

declare(strict_types=1);

namespace App\Modules\User\Domain\Repository;

use App\Modules\User\Domain\Entity\EmailChangeToken;
use App\Modules\User\Domain\Entity\User;

/**
 * Defines persistence operations for email-change verification tokens.
 */
interface EmailChangeTokenRepositoryInterface
{
    /**
     * Finds a token using its SHA-256 hash.
     */
    public function findByTokenHash(string $tokenHash): ?EmailChangeToken;

    /**
     * Finds all usable tokens associated with a user.
     *
     * @return EmailChangeToken[]
     */
    public function findUsableByUser(User $user): array;

    /**
     * Finds and locks a token inside an active transaction.
     */
    public function findByTokenHashForUpdate(string $tokenHash): ?EmailChangeToken;

    /**
     * Persists a token.
     */
    public function save(EmailChangeToken $token): void;

    /**
     * Persists multiple tokens.
     *
     * @param EmailChangeToken[] $tokens
     */
    public function saveMany(array $tokens): void;
}

