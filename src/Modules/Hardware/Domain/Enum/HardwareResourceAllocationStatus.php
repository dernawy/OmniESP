<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Enum;

/**
 * Represents the lifecycle state of a resource allocation.
 */
enum HardwareResourceAllocationStatus: string
{
    case PROPOSED = 'proposed';
    case ALLOCATED = 'allocated';
    case RELEASED = 'released';
    case REJECTED = 'rejected';

    /**
     * Returns a user-friendly status label.
     */
    public function label(): string
    {
        return match ($this) {self::PROPOSED => 'Proposed',self::ALLOCATED => 'Allocated',self::RELEASED => 'Released',self::REJECTED => 'Rejected',};
    }

    /**
     * Indicates whether this allocation currently reserves a resource.
     */
    public function reservesResource(): bool
    {
        return $this === self::ALLOCATED;
    }

    /**
     * Indicates whether the allocation can transition to another state.
     */
    public function isFinal(): bool
    {
        return in_array($this, [self::RELEASED, self::REJECTED,], true);
    }
}
