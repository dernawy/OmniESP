<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Service;

use App\Modules\Project\Domain\Entity\ProjectRevision;
use App\Modules\Project\Domain\Entity\ProjectRevisionChange;
use App\Modules\Project\Domain\Enum\ProjectRevisionChangeType;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionChangeData;
use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;

/**
 * Builds immutable change records by comparing project revision snapshots.
 */
final readonly class ProjectRevisionChangeFactory
{
    /**
     * Creates the change records for a new revision.
     *
     * @return list<ProjectRevisionChange>
     */
    public function createChanges(ProjectRevision $revision, ?ProjectRevisionSnapshot $previousSnapshot, ProjectRevisionSnapshot $currentSnapshot, string $actorId): array {

        if ($previousSnapshot === null) {
            return [
                ProjectRevisionChange::record(
                    $revision,
                    ProjectRevisionChangeType::PROJECT_CREATED,
                    '/project',
                    new ProjectRevisionChangeData(null, $currentSnapshot->toArray()),
                    $actorId
                ),
            ];
        }

        $previous = $previousSnapshot->toArray();
        $current = $currentSnapshot->toArray();

        $changes = [];

        $this->appendChange(
            $changes,
            $revision,
            $actorId,
            $previous['project']['name'] ?? null,
            $current['project']['name'] ?? null,
            ProjectRevisionChangeType::PROJECT_UPDATED,
            '/project/name'
        );

        $this->appendChange(
            $changes,
            $revision,
            $actorId,
            $previous['project']['description'] ?? null,
            $current['project']['description'] ?? null,
            ProjectRevisionChangeType::PROJECT_UPDATED,
            '/project/description'
        );

        $this->appendChange(
            $changes,
            $revision,
            $actorId,
            $previous['project']['type_code'] ?? null,
            $current['project']['type_code'] ?? null,
            ProjectRevisionChangeType::PROJECT_TYPE_CHANGED,
            '/project/type_code'
        );

        $this->appendChange(
            $changes,
            $revision,
            $actorId,
            $previous['project']['metadata'] ?? [],
            $current['project']['metadata'] ?? [],
            ProjectRevisionChangeType::METADATA_CHANGED,
            '/project/metadata'
        );

        $this->appendChange(
            $changes,
            $revision,
            $actorId,
            $previous['structure'] ?? [],
            $current['structure'] ?? [],
            ProjectRevisionChangeType::STRUCTURE_NODE_UPDATED,
            '/structure'
        );

        $this->appendChange(
            $changes,
            $revision,
            $actorId,
            $previous['configuration'] ?? [],
            $current['configuration'] ?? [],
            ProjectRevisionChangeType::CONFIGURATION_CHANGED,
            '/configuration'
        );

        return $changes;
    }

    /**
     * Appends a change only when the compared values differ.
     *
     * @param list<ProjectRevisionChange> $changes
     */
    private function appendChange(array &$changes, ProjectRevision $revision, string $actorId, mixed $before, mixed $after, ProjectRevisionChangeType $type, string $path): void {

        if ($before === $after) {
            return;
        }

        $changes[] = ProjectRevisionChange::record($revision, $type, $path, new ProjectRevisionChangeData($this->wrapValue($before), $this->wrapValue($after)), $actorId);
    }

    /**
     * Converts a scalar or array into the associative structure required
     * by ProjectRevisionChangeData.
     *
     * @return array<string,mixed>|null
     */
    private function wrapValue(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (is_array($value) && !array_is_list($value)) {
            return $value;
        }

        return ['value' => $value];
    }
}
