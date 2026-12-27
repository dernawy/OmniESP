<?php


declare(strict_types=1);

namespace App\Modules\Firmware\Domain\Enum;

enum FirmwareGenerationAttemptStatus: string
{
    case QUEUED = 'QUEUED';
    case GENERATING = 'GENERATING';
    case GENERATED = 'GENERATED';
    case FAILED = 'FAILED';
}
