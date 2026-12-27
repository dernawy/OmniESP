<?php

declare(strict_types=1);

namespace App\Modules\Library\Domain\Enum;

enum UserLibraryStatus: string
{
    case ACTIVE = 'ACTIVE';
    case ARCHIVED = 'ARCHIVED';
}
