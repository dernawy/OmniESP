<?php


declare(strict_types=1);

namespace App\Modules\Project\Domain\Enum;

/**
 * Defines the lifecycle states of a project.
 *
 * Project lifecycle is independent of the lifecycle of any device belonging
 * to the project.
 *
 * DRAFT:
 * The project has been created but has not yet been activated.
 *
 * ACTIVE:
 * The project is active and may receive new working drafts and revisions.
 *
 * ARCHIVED:
 * The project has been archived. New working drafts and lifecycle changes
 * are no longer permitted.
 */
enum ProjectStatus: string
{
    case DRAFT = 'draft';

    case ACTIVE = 'active';

    case ARCHIVED = 'archived';

    /**
     * Determines whether the project may create a new working draft.
     *
     * Active projects may continue evolving through new drafts. Archived
     * projects cannot create new drafts.
     */
    public function canCreateDraft(): bool
    {
        return $this !== self::ARCHIVED;
    }

    /**
     * Determines whether the project may be activated.
     *
     * Only a draft project can transition to the active state.
     */
    public function canActivate(): bool
    {
        return $this === self::DRAFT;
    }

    /**
     * Determines whether the project may be archived.
     *
     * Draft and active projects may be archived.
     */
    public function canArchive(): bool
    {
        return $this !== self::ARCHIVED;
    }

    /**
     * Determines whether a transition to the supplied status is permitted.
     *
     * Supported transitions:
     * - DRAFT -> ACTIVE
     * - DRAFT -> ARCHIVED
     * - ACTIVE -> ARCHIVED
     *
     * A transition to the current status is not considered a valid transition.
     */
    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::DRAFT => in_array($target, [self::ACTIVE, self::ARCHIVED], true),
            self::ACTIVE => $target === self::ARCHIVED,
            self::ARCHIVED => false,
        };
    }
}
