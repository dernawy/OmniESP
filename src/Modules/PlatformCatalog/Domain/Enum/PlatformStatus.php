<?php

declare(strict_types=1);

namespace App\Modules\PlatformCatalog\Domain\Enum;

enum PlatformStatus: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case DEPRECATED = 'deprecated';
    case DISABLED = 'disabled';

    public function isSelectable(): bool
    {
        return $this === self::ACTIVE;
    }

    public function canBeActivated(): bool
    {
        return $this === self::DRAFT
            || $this === self::DISABLED;
    }

    public function canBeDeprecated(): bool
    {
        return $this === self::ACTIVE;
    }
}
