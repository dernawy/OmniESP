<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\DTO;

use App\Modules\Project\Domain\Entity\ProjectRevision;

/**
 * Represents the result of a successful project publication.
 */
final readonly class ProjectPublicationResult
{
    /**
     * @param ProjectRevision $revision The newly published revision.
     * @param int $changeCount Number of recorded change entries.
     */
    public function __construct(private ProjectRevision $revision, private int $changeCount) {
    }

    /**
     * Returns the published revision.
     */
    public function getRevision(): ProjectRevision
    {
        return $this->revision;
    }

    /**
     * Returns the number of recorded changes.
     */
    public function getChangeCount(): int
    {
        return $this->changeCount;
    }
}
