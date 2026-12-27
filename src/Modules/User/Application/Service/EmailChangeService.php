<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Service;

use App\Modules\User\Application\Exception\EmailChangeException;
use App\Modules\User\Domain\Entity\EmailChangeToken;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Repository\EmailChangeTokenRepositoryInterface;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Random\RandomException;
use Throwable;

/**
 * Handles email-address change requests and ownership verification.
 *
 * Only SHA-256 hashes of verification tokens are persisted.
 * The plaintext token is returned to the calling application layer
 * so that it can be delivered to the proposed email address.
 */
final class EmailChangeService
{
    /**
     * Verification tokens remain valid for 24 hours.
     */
    private const TOKEN_LIFETIME_HOURS = 24;

    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly UserRepositoryInterface $userRepository, private readonly EmailChangeTokenRepositoryInterface $tokenRepository) {
    }

    /**
     * Starts a new email-address change request.
     *
     * Previous usable verification tokens are invalidated before the new
     * token is stored. The user and token changes are committed together.
     *
     * @throws EmailChangeException When the address is invalid, unavailable,
     * @throws \DateMalformedStringException
     * @throws Exception
     * @throws RandomException
     * @throws Throwable
     *                              or the account cannot request a change.
     */
    public function requestEmailChange(User $user, string $newEmail): string
    {
        $newEmail = mb_strtolower(trim($newEmail));

        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            throw new EmailChangeException('Please provide a valid email address.', 'email');
        }

        if (!$user->canAuthenticate()) {
            throw new EmailChangeException('Your account cannot currently change its email address.');
        }

        if ($newEmail === $user->getEmail()) {
            throw new EmailChangeException('The new email address must be different from your current address.', 'email');
        }

        // Generate a cryptographically secure verification token.
        $plainToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $plainToken);

        $expiresAt = new DateTimeImmutable(sprintf('+%d hours', self::TOKEN_LIFETIME_HOURS));

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {

            // Lock the account before checking or changing its email addresses.
            $lockedUser = $this->userRepository->findByIdForUpdate($user->getId());

            if ($lockedUser === null || !$lockedUser->canAuthenticate()) {
                throw new EmailChangeException('Your account cannot currently change its email address.');
            }

            if ($newEmail === $lockedUser->getEmail()) {
                throw new EmailChangeException('The new email address must be different from your current address.', 'email');
            }

            // Check that another account does not own the proposed address.
            if ($this->userRepository->existsByEmail($newEmail)) {
                throw new EmailChangeException('This email address is already associated with another account.', 'email');
            }

            // Check that another account has not reserved this address.
            if ($this->userRepository->existsByPendingEmail($newEmail)) {
                throw new EmailChangeException(
                    'This email address is already reserved by another account.',
                    'email'
                );
            }

            // Invalidate every previous usable request for this account.
            foreach ($this->tokenRepository->findUsableByUser($lockedUser) as $previousToken) {
                $previousToken->invalidate();
            }

            // Replace the pending address.
            $lockedUser->setPendingEmail($newEmail);

            // Persist only the hash, never the plaintext verification token.
            $token = new EmailChangeToken($lockedUser, $tokenHash, $newEmail, $expiresAt);

            $this->tokenRepository->save($token);

            $this->entityManager->flush();
            $connection->commit();

            return $plainToken;
        }
        catch (UniqueConstraintViolationException $exception) {

            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw new EmailChangeException('This email address is no longer available.', 'email', $exception);
        }
        catch (\Throwable $exception) {

            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Verifies a pending email-address change.
     *
     * The user is locked before the token to maintain a consistent
     * database-locking order across the email-change workflow.
     *
     * The operation is transactional: the email address is changed
     * only when the verification token is valid and belongs to the
     * user's current pending email address.
     *
     * @return array{
     *     previousEmail: string,
     *     newEmail: string,
     *     firstName: string
     * }|null
     * @throws Exception
     * @throws Throwable
     */
    public function verifyEmailChange(string $plainToken): ?array
    {
        // Reject malformed tokens before performing database queries.
        if (!preg_match('/\A[a-f0-9]{64}\z/', $plainToken)) {
            return null;
        }

        $tokenHash = hash('sha256', $plainToken);

        // Perform an initial lookup to identify the account to lock.
        $initialToken = $this->tokenRepository->findByTokenHash($tokenHash);

        if ($initialToken === null) {
            return null;
        }

        $userId = $initialToken->getUser()->getId();

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {

            // Always lock the user before locking the verification token.
            $user = $this->userRepository->findByIdForUpdate($userId);

            if ($user === null) {
                $connection->commit();

                return null;
            }

            // Re-fetch the token under a pessimistic write lock.
            $token = $this->tokenRepository->findByTokenHashForUpdate($tokenHash);

            if ($token === null || $token->getUser()->getId() !== $user->getId() || !$token->isUsable() || !$user->canAuthenticate() || $user->getPendingEmail() === null || $user->getPendingEmail() !== $token->getPendingEmail()) {

                $connection->commit();

                return null;
            }

            // Prevent confirmation if the proposed address is now in use
            // by another account.
            if ($this->userRepository->existsByEmail($token->getPendingEmail())) {

                $token->invalidate();
                $user->cancelPendingEmailChange();

                $this->entityManager->flush();
                $connection->commit();

                return null;
            }

            // Capture the old address before confirming the change.
            $previousEmail = $user->getEmail();

            // Mark the current token as consumed.
            $token->markAsUsed();

            // Invalidate every other usable email-change token for this user.
            foreach ($this->tokenRepository->findUsableByUser($user) as $otherToken) {

                if ($otherToken->getId() !== $token->getId()) {
                    $otherToken->invalidate();
                }
            }

            // Promote the verified pending address to the official address.
            $user->confirmPendingEmail();

            $result = ['previousEmail' => $previousEmail, 'newEmail' => $user->getEmail(), 'firstName' => $user->getFirstName(),];

            // Persist the email change and token invalidations together.
            $this->entityManager->flush();

            $connection->commit();

            return $result;
        }
        catch (Throwable $exception) {

            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Checks whether an email-change token is currently valid.
     *
     * This method is intended for displaying the confirmation page.
     * The actual verification operation always checks the token again
     * inside a transaction.
     */
    public function isTokenValid(string $plainToken): bool
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $plainToken)) {
            return false;
        }

        $token = $this->tokenRepository->findByTokenHash(hash('sha256', $plainToken));

        return $token !== null && $token->isUsable() && $token->getUser()->getPendingEmail() !== null && $token->getUser()->getPendingEmail() === $token->getPendingEmail();
    }
}
