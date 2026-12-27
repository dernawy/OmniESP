<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Enum;

/**
 * Defines the lifecycle states of reusable configuration templates.
 */
enum ConfigurationTemplateStatus: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case ARCHIVED = 'archived';

    /**
     * Indicates whether the template can be applied to a project.
     */
    public function isSelectable(): bool
    {
        return $this === self::ACTIVE;
    }

    /**
     * Indicates whether the template can still be modified.
     */
    public function isEditable(): bool
    {
        return $this === self::DRAFT;
    }
}
