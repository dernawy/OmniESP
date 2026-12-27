<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Enum;

/**
 * Represents the lifecycle of a project invitation.
 */
enum ProjectInvitationStatus: string
{
    case PENDING = 'pending';
    case ACCEPTED = 'accepted';
    case REVOKED = 'revoked';
    case EXPIRED = 'expired';
}
