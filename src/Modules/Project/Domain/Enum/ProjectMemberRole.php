<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Enum;

/**
 * Defines the permissions granted to a project member.
 */
enum ProjectMemberRole: string
{
    /**
     * Can manage project settings and other memberships.
     */
    case ADMIN = 'admin';

    /**
     * Can edit project drafts and project configuration.
     */
    case EDITOR = 'editor';

    /**
     * Can view project information and revision history.
     */
    case VIEWER = 'viewer';

    /**
     * Determines whether the role permits reading the project.
     */
    public function canView(): bool
    {
        return true;
    }

    /**
     * Determines whether the role permits modifying project content.
     */
    public function canEdit(): bool
    {
        return $this === self::ADMIN || $this === self::EDITOR;
    }

    /**
     * Determines whether the role permits managing project memberships.
     */
    public function canManageMembers(): bool
    {
        return $this === self::ADMIN;
    }

    /**
     * Determines whether the role permits administrative project actions.
     */
    public function canManageProject(): bool
    {
        return $this === self::ADMIN;
    }
}
