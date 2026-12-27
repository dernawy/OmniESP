<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\Enum;

enum UserLibraryVersionStatus: string
{
    case PENDING_VALIDATION = 'PENDING_VALIDATION';
    case AVAILABLE = 'AVAILABLE';
    case REJECTED = 'REJECTED';
}

