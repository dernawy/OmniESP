<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\Enum;

/**
 * Represents the lifecycle state of a firmware source package.
 */
enum FirmwareStatus: string
{
    case DRAFT = 'draft';
    case QUEUED = 'queued';
    case GENERATING = 'generating';
    case GENERATED = 'generated';
    case INVALID = 'invalid';
    case ARCHIVED = 'archived';

    /**
     * Determines whether the firmware can be modified.
     */
    public function isEditable(): bool
    {
        return $this === self::DRAFT || $this === self::INVALID;
    }

    /**
     * Determines whether source generation can be started.
     */
    public function canStartGeneration(): bool
    {
        return $this->isEditable();
    }

    /**
     * Determines whether the firmware has generated source files.
     */
    public function hasGeneratedSource(): bool
    {
        return $this === self::GENERATED || $this === self::INVALID;
    }

    /**
     * Determines whether the firmware can be archived.
     */
    public function canArchive(): bool
    {
        return $this !== self::ARCHIVED && $this !== self::GENERATING && $this !== self::QUEUED;
    }

    /**
     * Determines whether the firmware can be restored for editing.
     */
    public function canReopen(): bool
    {
        return $this === self::GENERATED || $this === self::INVALID;
    }
}
