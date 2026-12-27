<?php

declare(strict_types=1);

namespace App\Modules\ProjectType\Domain\Enum;

/**
 * Defines the lifecycle states of a project type.
 */
enum ProjectTypeStatus: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case DEPRECATED = 'deprecated';
    case ARCHIVED = 'archived';

    /**
     * Determines whether projects may select this type.
     */
    public function isSelectable(): bool
    {
        return $this === self::ACTIVE;
    }

    /**
     * Determines whether the type can be edited.
     */
    public function isEditable(): bool
    {
        return $this === self::DRAFT || $this === self::ACTIVE;
    }

    /**
     * Determines whether the type can be deprecated.
     */
    public function canBeDeprecated(): bool
    {
        return $this === self::ACTIVE;
    }

    /**
     * Determines whether the type can be archived.
     */
    public function canBeArchived(): bool
    {
        return $this === self::DRAFT || $this === self::DEPRECATED;
    }
}
