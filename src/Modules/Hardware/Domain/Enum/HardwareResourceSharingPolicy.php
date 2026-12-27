<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Defines how multiple consumers may use a hardware resource.
 *
 * Sharing is not automatically allowed just because two components use
 * the same interface. The resource definition must explicitly permit it.
 */
enum HardwareResourceSharingPolicy: string
{
    /**
     * Only one allocation may reserve this resource at a time.
     */
    case EXCLUSIVE = 'exclusive';

    /**
     * Multiple allocations may share the resource when the project
     * configuration explicitly allows compatible sharing.
     */
    case SHARED_COMPATIBLE = 'shared_compatible';

    /**
     * Multiple consumers may use the resource, subject to capacity limits.
     */
    case CAPACITY_LIMITED = 'capacity_limited';

    /**
     * The resource is informational and does not reserve an exclusive slot.
     */
    case NON_EXCLUSIVE = 'non_exclusive';

    public function label(): string
    {
        return match ($this) {
            self::EXCLUSIVE => 'Exclusive',
            self::SHARED_COMPATIBLE => 'Shared when compatible',
            self::CAPACITY_LIMITED => 'Capacity limited',
            self::NON_EXCLUSIVE => 'Non-exclusive',
        };
    }
}
