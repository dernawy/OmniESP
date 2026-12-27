<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Service;

use App\Modules\User\Domain\Entity\EmailVerificationToken;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Enum\UserStatus;
use App\Modules\User\Domain\Repository\EmailVerificationTokenRepositoryInterface;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Random\RandomException;
use RuntimeException;

/**
 * Coordinates the application workflow for user email verification.
 *
 * Responsibilities:
 * - Issue cryptographically secure email verification tokens.
 * - Persist only SHA-256 hashes of the original tokens.
 * - Invalidate previous usable tokens when issuing a replacement.
 * - Verify tokens inside database transactions.
 * - Prevent concurrent token issuance and consumption through
 *   pessimistic database row locks.
 * - Mark the email as verified and activate the account after
 *   successful verification.
 *
 * Email delivery is deliberately outside this service. The caller
 * receives the original token and is responsible for passing it to
 * the configured notification or email-delivery component.
 *
 * Security considerations:
 * - Original tokens are never stored in the database.
 * - Tokens contain 32 cryptographically secure random bytes.
 * - Tokens are single-use and expire after 24 hours.
 * - Unknown, expired, invalidated and consumed tokens are rejected.
 * - Database changes are committed transactionally.
 */
final class EmailVerificationService
{
    /**
     * Number of hours for which an issued verification token remains valid.
     */
    private const TOKEN_LIFETIME_HOURS = 24;

    /**
     * Constructs the email verification application service.
     *
     * @param EntityManagerInterface $entityManager Doctrine entity manager
     *                                               used for transactions.
     * @param UserRepositoryInterface $userRepository User persistence contract.
     * @param EmailVerificationTokenRepositoryInterface $tokenRepository
     *                                                   Token persistence contract.
     */
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly UserRepositoryInterface $userRepository, private readonly EmailVerificationTokenRepositoryInterface $tokenRepository,) {
    }

    /**
     * Issues a new email verification token for a pending account.
     *
     * If a transaction is already active, this method participates in it.
     * Otherwise, it manages its own transaction.
     *
     * This allows registration to persist the user and verification token
     * atomically without introducing an unnecessary nested transaction.
     *
     * @param User $user Account requiring email verification.
     *
     * @return string Cryptographically secure, URL-safe hexadecimal token.
     *
     * @throws RuntimeException If the account no longer exists.
     * @throws InvalidArgumentException If the account is not awaiting
     * @throws Exception
     * @throws RandomException
     *                                  email verification.
     */
    public function issueToken(User $user): string
    {
        // Generate a cryptographically secure token.
        $plainToken = bin2hex(random_bytes(32));

        // Store only the SHA-256 hash of the original token.
        $tokenHash = hash('sha256', $plainToken);

        $connection = $this->entityManager->getConnection();

        // Determine whether this method must manage its own transaction.
        $ownsTransaction = !$connection->isTransactionActive();

        if ($ownsTransaction) {
            $connection->beginTransaction();
        }

        try {
            // Lock the user row to serialize token issuance.
            $lockedUser = $this->userRepository->findByIdForUpdate(
                $user->getId()
            );

            if ($lockedUser === null) {
                throw new RuntimeException(
                    'The account could not be found for verification.'
                );
            }

            // Only pending-verification accounts may receive these tokens.
            if (
                $lockedUser->getStatus() !== UserStatus::PENDING_VERIFICATION
                || $lockedUser->getEmailVerifiedAt() !== null
            ) {
                throw new InvalidArgumentException(
                    'This account is not awaiting email verification.'
                );
            }

            $now = new DateTimeImmutable();

            // Invalidate previously usable verification tokens.
            $existingTokens = $this->tokenRepository->findUsableByUser(
                $lockedUser,
            );

            foreach ($existingTokens as $existingToken) {
                $existingToken->invalidate($now);
            }

            // Create a replacement token with a 24-hour lifetime.
            $expiresAt = $now->modify(
                '+' . self::TOKEN_LIFETIME_HOURS . ' hours'
            );

            $verificationToken = new EmailVerificationToken(
                $lockedUser,
                $tokenHash,
                $expiresAt
            );

            // Persist without flushing; the transaction owner will flush.
            $this->tokenRepository->save($verificationToken);

            // Commit only if this method started the transaction.
            if ($ownsTransaction) {
                $this->entityManager->flush();
                $connection->commit();
            }

            return $plainToken;
        } catch (\Throwable $exception) {
            // Roll back only the transaction owned by this method.
            if ($ownsTransaction && $connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * Verifies an email verification token and activates its account.
     *
     * The verification process uses a consistent database lock order:
     * 1. Initially locate the token without locking it.
     * 2. Lock the associated user row.
     * 3. Lock and reload the verification token.
     *
     * This order matches issueToken() and reduces the possibility of
     * deadlocks between concurrent issuance and verification requests.
     *
     * The operation succeeds only when:
     * - The supplied token has the expected hexadecimal format.
     * - A matching token exists.
     * - The token has not expired.
     * - The token has not already been used.
     * - The token has not been invalidated.
     * - The associated account is still pending email verification.
     * - The associated account has not already been verified.
     *
     * Token consumption, email verification and account activation
     * are committed together in a single database transaction.
     *
     * @param string $plainToken Original token received by the user.
     *
     * @return bool True if verification succeeded; otherwise false.
     */
    public function verifyToken(string $plainToken): bool
    {
        /*
         * Issued tokens are 64 lowercase hexadecimal characters.
         * Reject malformed input before performing a database lookup.
         */
        if (!preg_match('/^[a-f0-9]{64}$/D', $plainToken)) {
            return false;
        }

        /*
         * Calculate the SHA-256 hash of the original token.
         * The original token is never used for database lookup.
         */
        $tokenHash = hash('sha256', $plainToken);

        return $this->entityManager->wrapInTransaction(function (EntityManagerInterface $entityManager) use ($tokenHash): bool {
                /*
                 * Perform an initial unlocked lookup to identify
                 * the account associated with this verification token.
                 */
                $initialToken = $this->tokenRepository->findByTokenHash($tokenHash);

                if ($initialToken === null) {
                    return false;
                }

                /*
                 * Lock the associated user before locking the token.
                 *
                 * This follows the same User -> Token lock ordering
                 * used by issueToken().
                 */
                $lockedUser = $this->userRepository->findByIdForUpdate($initialToken->getUser()->getId());

                if ($lockedUser === null) {
                    return false;
                }

                /*
                 * Reload and lock the token after acquiring the user lock.
                 *
                 * Another request may have consumed or invalidated it
                 * while this request was waiting for the user lock.
                 */
                $token = $this->tokenRepository->findByTokenHashForUpdate($tokenHash);

                if ($token === null) {
                    return false;
                }

                /*
                 * Ensure the token still belongs to the locked account.
                 */
                if ($token->getUser()->getId() !== $lockedUser->getId()) {
                    return false;
                }

                $now = new DateTimeImmutable();

                /*
                 * Reject expired, consumed or invalidated tokens.
                 */
                if (!$token->isUsable($now)) {
                    return false;
                }

                /*
                 * A verification token must not activate an account
                 * that has already moved to another lifecycle state.
                 */
                if ($lockedUser->getStatus() !== UserStatus::PENDING_VERIFICATION || $lockedUser->getEmailVerifiedAt() !== null) {
                    return false;
                }

                /*
                 * Consume the token and complete the account transition.
                 * All changes are committed atomically.
                 */
                $token->markAsUsed($now);

                $lockedUser->markEmailAsVerified($now);
                $lockedUser->setStatus(UserStatus::ACTIVE);

                /*
                 * Persist the account changes without flushing immediately.
                 * The transaction will flush all managed changes before commit.
                 */
                $this->userRepository->save($lockedUser, false);

                return true;
            }
        );
    }
}
