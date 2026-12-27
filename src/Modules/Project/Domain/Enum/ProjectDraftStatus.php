<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Enum;

/**
 * Defines the lifecycle state of a mutable project draft.
 *
 * ACTIVE drafts can be modified. DISCARDED drafts are retained as historical
 * working copies but cannot be modified or reactivated.
 */
enum ProjectDraftStatus: string
{
    case ACTIVE = 'active';

    case DISCARDED = 'discarded';
}
