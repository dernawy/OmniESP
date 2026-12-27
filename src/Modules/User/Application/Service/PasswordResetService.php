<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Service;

use App\Modules\User\Domain\Entity\PasswordResetToken;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Enum\UserStatus;
use App\Modules\User\Domain\Repository\PasswordResetTokenRepositoryInterface;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Handles the password-recovery lifecycle.
 *
 * This service generates secure reset tokens, invalidates previous tokens,
 * validates reset requests and replaces user passwords.
 *
 * Only SHA-256 hashes of reset tokens are persisted.
 */
final readonly class PasswordResetService
{
    /**
     * Password-reset tokens remain valid for one hour.
     */
    private const TOKEN_LIFETIME_MINUTES = 60;

    public function __construct(private EntityManagerInterface $entityManager, private UserRepositoryInterface $userRepository, private PasswordResetTokenRepositoryInterface $tokenRepository, private UserPasswordHasherInterface $passwordHasher,) {
    }

    /**
     * Generates a password-reset token for an account.
     *
     * Returns null when the account does not exist or cannot authenticate.
     * Returning the same public response for all email addresses helps
     * prevent account enumeration.
     *
     * @param string $email Account email address.
     *
     * @return string|null Plaintext token to be sent by email.
     * @throws \DateMalformedIntervalStringException
     */
    public function requestPasswordReset(string $email): ?string
    {
        $user = $this->userRepository->findByEmail(mb_strtolower(trim($email)));

        if ($user === null || !$user->canAuthenticate()) {
            return null;
        }

        // Generate a cryptographically secure, 64-character hexadecimal token.
        $plainToken = bin2hex(random_bytes(32));

        // Store only the SHA-256 hash, never the plaintext token.
        $tokenHash = hash('sha256', $plainToken);

        $expiresAt = (new DateTimeImmutable())->add(new DateInterval('PT' . self::TOKEN_LIFETIME_MINUTES . 'M'));

        $this->entityManager->wrapInTransaction(
            function () use ($user, $tokenHash, $expiresAt): void {
                // Always acquire locks in User -> Token order.
                $lockedUser = $this->userRepository->findByIdForUpdate($user->getId());

                if ($lockedUser === null || !$lockedUser->canAuthenticate()) {
                    throw new \DomainException('The account cannot request a password reset.');
                }

                // Invalidate previous usable tokens.
                $previousTokens = $this->tokenRepository->findUsableByUser($lockedUser);

                foreach ($previousTokens as $previousToken) {
                    $previousToken->invalidate();
                }

                // Create and persist the new token.
                $newToken = new PasswordResetToken($lockedUser, $tokenHash, $expiresAt);

                $this->tokenRepository->saveMany([...$previousTokens, $newToken,]);
            }
        );

        return $plainToken;
    }

    /**
     * Changes a user's password using a valid password-reset token.
     *
     * The operation is performed inside a database transaction. The user
     * is locked before the token to preserve the application's consistent
     * locking order.
     *
     * After a successful password change:
     * - The submitted reset token is marked as used.
     * - All other usable reset tokens belonging to the user are invalidated.
     * - The new password is securely hashed before being persisted.
     *
     * Changing the password hash also allows Symfony's security system to
     * detect that existing authenticated sessions belong to an outdated
     * version of the user account.
     *
     * @param string $plainToken       The plaintext password-reset token.
     * @param string $newPlainPassword The new plaintext password.
     *
     * @return bool True when the password was changed; otherwise false.
     */
    public function resetPassword(string $plainToken, string $newPlainPassword): bool {

        // Reject malformed tokens before accessing the database.
        if (!preg_match('/^[a-f0-9]{64}$/', $plainToken)) {
            return false;
        }

        // Calculate the hash used to locate the stored token.
        $tokenHash = hash('sha256', $plainToken);

        // Locate the token to identify its associated user.
        $initialToken = $this->tokenRepository->findByTokenHash($tokenHash);

        if ($initialToken === null) {
            return false;
        }

        $userId = $initialToken->getUser()->getId();

        // Execute the password change and token invalidation atomically.
        return $this->entityManager->wrapInTransaction(function () use ($tokenHash, $userId, $newPlainPassword): bool {

                // Lock the user first to maintain consistent lock ordering.
                $user = $this->userRepository->findByIdForUpdate($userId);

                if ($user === null || !$user->canAuthenticate()) {
                    return false;
                }

                // Lock the requested token after locking its user.
                $token = $this->tokenRepository->findByTokenHashForUpdate($tokenHash);

                // Recheck token ownership and usability inside the transaction.
                if ($token === null || $token->getUser()->getId() !== $user->getId() || !$token->isUsable()) {
                    return false;
                }

                // Mark the submitted token as used.
                $token->markAsUsed();

                // Invalidate every other outstanding reset token for this user.
                foreach ($this->tokenRepository->findUsableByUser($user) as $otherToken) {
                    $otherToken->invalidate();
                }

                // Hash the new password using Symfony's configured hasher.
                $hashedPassword = $this->passwordHasher->hashPassword($user, $newPlainPassword);

                // Update the user's password.
                $user->setPassword($hashedPassword);

                // Persist the password change and token updates together.
                $this->entityManager->flush();

                return true;
            }
        );
    }

    /**
     * Determines whether a password-reset token is valid.
     *
     * This method allows the presentation layer to reject invalid,
     * expired, used or invalidated tokens before displaying the form.
     *
     * @param string $plainToken Plaintext token from the reset URL.
     */
    public function isTokenValid(string $plainToken): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $plainToken)) {
            return false;
        }

        $token = $this->tokenRepository->findByTokenHash(hash('sha256', $plainToken));

        return $token !== null && $token->isUsable() && $token->getUser()->canAuthenticate();
    }
}
