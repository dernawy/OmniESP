<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Contract;

/**
 * Validates project type codes against the project-type catalog.
 *
 * Project stores a stable type code and does not own catalog definitions.
 */
interface ProjectTypeReferenceValidatorInterface
{
    /**
     * Ensures that a project type exists and is selectable.
     *
     * @throws \DomainException When the type does not exist or is unavailable.
     */
    public function assertSelectable(string $typeCode): void;
}
