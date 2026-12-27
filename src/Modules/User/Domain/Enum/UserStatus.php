<?php

declare(strict_types=1);

namespace App\Modules\User\Domain\Enum;

/**
 * Defines the possible lifecycle statuses of a platform user account.
 *
 * This enumeration is the authoritative list of account statuses used
 * by the User module.
 *
 * Account lifecycle:
 *
 * - PENDING_VERIFICATION: A publicly registered account awaiting email
 *   verification.
 * - PENDING_ACTIVATION: An administrator-created account awaiting the
 *   required activation or password-setup process.
 * - ACTIVE: The account is activated and may authenticate.
 * - SUSPENDED: The account has been temporarily blocked by an administrator.
 * - DEACTIVATED: The account has been permanently or administratively
 *   deactivated.
 *
 * Authentication must only be permitted for ACTIVE accounts.
 *
 * This enum deliberately contains no persistence or authentication logic.
 * Those responsibilities belong to the User entity and Security module.
 */
enum UserStatus: string
{
    case PENDING_VERIFICATION = 'pending_verification';
    case PENDING_ACTIVATION = 'pending_activation';
    case ACTIVE = 'active';
    case SUSPENDED = 'suspended';
    case DEACTIVATED = 'deactivated';

    /**
     * Determines whether the account may authenticate.
     */
    public function allowsAuthentication(): bool
    {
        return $this === self::ACTIVE;
    }

    /**
     * Returns a human-readable status label.
     */
    public function label(): string
    {
        return match ($this) {
            self::PENDING_VERIFICATION => 'Pending email verification',
            self::PENDING_ACTIVATION => 'Pending activation',
            self::ACTIVE => 'Active',
            self::SUSPENDED => 'Suspended',
            self::DEACTIVATED => 'Deactivated',
        };
    }

    /**
     * Determines whether an administrator may transition
     * an account from this status to the requested status.
     *
     * Email verification is deliberately not an administrative
     * status transition. It must use the verification workflow.
     */
    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::PENDING_VERIFICATION => false,

            self::PENDING_ACTIVATION => in_array($target, [self::ACTIVE, self::DEACTIVATED], true),

            self::ACTIVE => in_array($target, [self::SUSPENDED, self::DEACTIVATED], true),

            self::SUSPENDED => in_array($target, [self::ACTIVE, self::DEACTIVATED], true),

            self::DEACTIVATED => false,
        };
    }
}
