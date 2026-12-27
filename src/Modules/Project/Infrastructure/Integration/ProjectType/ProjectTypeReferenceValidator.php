<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Integration\ProjectType;

use App\Modules\Project\Application\Contract\ProjectTypeReferenceValidatorInterface;
use App\Modules\ProjectType\Domain\Repository\ProjectTypeRepositoryInterface;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeCode;
use DomainException;

/**
 * Validates project type references against the ProjectType catalog.
 *
 * This adapter keeps the Project module independent of ProjectType
 * persistence and implementation details.
 */
final readonly class ProjectTypeReferenceValidator implements ProjectTypeReferenceValidatorInterface
{
    public function __construct(
        private ProjectTypeRepositoryInterface $projectTypeRepository,
    ) {
    }

    /**
     * Ensures that a project type exists and is currently selectable.
     *
     * @throws DomainException When the code is invalid, unknown or not selectable.
     */
    public function assertSelectable(string $typeCode): void
    {
        try {
            $code = new ProjectTypeCode($typeCode);
        } catch (\InvalidArgumentException $exception) {
            throw new DomainException(
                sprintf('Project type code "%s" is invalid.', $typeCode),
                previous: $exception
            );
        }

        $projectType = $this->projectTypeRepository->findByCode($code);

        if ($projectType === null) {
            throw new DomainException(
                sprintf('Project type "%s" does not exist.', $code->getValue())
            );
        }

        if (!$projectType->isSelectable()) {
            throw new DomainException(
                sprintf('Project type "%s" is not currently selectable.', $code->getValue())
            );
        }
    }
}
