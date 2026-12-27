<?php

declare(strict_types=1);

namespace App\Modules\Build\Domain\Enum;

enum BuildArtifactType: string
{
    case FIRMWARE_BINARY = 'FIRMWARE_BINARY';
    case ELF_BINARY = 'ELF_BINARY';
    case MAP_FILE = 'MAP_FILE';
    case MANIFEST = 'MANIFEST';
    case OTHER = 'OTHER';
}
