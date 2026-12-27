<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Enum;

/**
 * Defines the types of organizational nodes in a project structure.
 *
 * GROUP:
 * A logical group used to organize project elements hierarchically.
 *
 * SECTION:
 * A named section used to divide a project into functional or architectural
 * areas.
 *
 * These nodes do not represent physical hardware or Device module entities.
 */
enum ProjectStructureNodeType: string
{
    case GROUP = 'group';

    case SECTION = 'section';
}
