<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Enum;

/**
 * Represents the lifecycle status of a project membership.
 */
enum ProjectMemberStatus: string
{
    /**
     * The member currently has the assigned permissions.
     */
    case ACTIVE = 'active';

    /**
     * The membership has been revoked.
     */
    case REVOKED = 'revoked';
}
