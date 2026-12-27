<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Contract;

/**
 * Defines the account checks required to accept a project invitation.
 *
 * The User integration must verify that the account is eligible and that
 * the supplied email is verified and belongs to that account.
 */
interface ProjectInvitationAccountValidatorInterface
{
    /**
     * Validates the accepting account and its verified email address.
     *
     * @param string $userId Authenticated user's UUID.
     * @param string $verifiedEmail Email address verified by the User module.
     *
     * @throws \DomainException If the account is ineligible or the email
     *                          is not verified for that account.
     */
    public function assertCanAcceptInvitation(string $userId, string $verifiedEmail,): void;
}
