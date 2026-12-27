<?php

declare(strict_types=1);

namespace App\Modules\Security\Infrastructure\Authentication\Checker;

use App\Modules\User\Domain\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Enforces OmniESP account-status restrictions during authentication.
 *
 * The checker runs before and after credential verification to ensure
 * that accounts which are not permitted to authenticate cannot log in.
 */
final class UserChecker implements UserCheckerInterface
{
    /**
     * Checks whether the account is allowed to authenticate.
     *
     * @throws CustomUserMessageAccountStatusException
     */
    public function checkPreAuth(UserInterface $user): void
    {
        $this->assertAccountCanAuthenticate($user);
    }

    /**
     * Checks account eligibility again after authentication.
     *
     * @throws CustomUserMessageAccountStatusException
     */
    public function checkPostAuth(UserInterface $user): void
    {
        $this->assertAccountCanAuthenticate($user);
    }

    /**
     * Rejects authentication when an OmniESP account is not active.
     *
     * Other UserInterface implementations are not restricted by
     * this module-specific checker.
     */
    private function assertAccountCanAuthenticate(UserInterface $user): void
    {
        if (!$user instanceof User) {
            return;
        }

        if (!$user->canAuthenticate()) {
            throw new CustomUserMessageAccountStatusException('Your account is not currently available for authentication.');
        }
    }
}
