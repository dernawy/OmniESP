<?php

declare(strict_types=1);

namespace App\Modules\Device\Domain\Enum;

/**
 * Represents the lifecycle status of a logical project device.
 */
enum DeviceStatus: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case ARCHIVED = 'archived';

    /**
     * Determines whether the device can receive configuration assignments.
     */
    public function canReceiveAssignments(): bool
    {
        return $this === self::ACTIVE;
    }

    /**
     * Determines whether the device can be modified.
     */
    public function isEditable(): bool
    {
        return $this !== self::ARCHIVED;
    }

    /**
     * Determines whether the device can be activated.
     */
    public function canActivate(): bool
    {
        return $this === self::DRAFT || $this === self::INACTIVE;
    }

    /**
     * Determines whether the device can be deactivated.
     */
    public function canDeactivate(): bool
    {
        return $this === self::ACTIVE;
    }

    /**
     * Determines whether the device can be archived.
     */
    public function canArchive(): bool
    {
        return $this !== self::ARCHIVED;
    }
}
