<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\DTO;

use App\Modules\Project\Domain\Entity\ProjectInvitation;

/**
 * Contains the result of creating a project invitation.
 *
 * The raw token is a temporary secret and must only be used to construct
 * the recipient's invitation URL.
 */
final readonly class ProjectInvitationResult
{
    public function __construct(private ProjectInvitation $invitation, private string $rawToken,) {
    }

    public function getInvitation(): ProjectInvitation
    {
        return $this->invitation;
    }

    /**
     * Returns the raw token for immediate delivery to the invitee.
     *
     * Callers must not log, persist, or expose this value to other users.
     */
    public function getRawToken(): string
    {
        return $this->rawToken;
    }
}
