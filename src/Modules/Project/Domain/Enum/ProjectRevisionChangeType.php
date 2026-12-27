<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Enum;

/**
 * Defines the categories of changes recorded in project revision history.
 */
enum ProjectRevisionChangeType: string
{
    case PROJECT_CREATED = 'project_created';

    case PROJECT_UPDATED = 'project_updated';

    case PROJECT_TYPE_CHANGED = 'project_type_changed';

    case METADATA_CHANGED = 'metadata_changed';

    case STRUCTURE_NODE_ADDED = 'structure_node_added';

    case STRUCTURE_NODE_UPDATED = 'structure_node_updated';

    case STRUCTURE_NODE_REMOVED = 'structure_node_removed';

    case CONFIGURATION_CHANGED = 'configuration_changed';

    case PROJECT_RESTORED = 'project_restored';
}
