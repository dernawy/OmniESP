<?php

declare(strict_types=1);

namespace App\Modules\ProjectType\Application\Service;

use App\Modules\ProjectType\Domain\Entity\ProjectType;
use App\Modules\ProjectType\Domain\Repository\ProjectTypeRepositoryInterface;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeCode;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeDescription;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeName;
use DomainException;

/**
 * Coordinates project type catalog management operations.
 */
final readonly class ProjectTypeManagementService
{
    public function __construct(
        private ProjectTypeRepositoryInterface $projectTypeRepository,
    ) {
    }

    /**
     * Creates a new project type in DRAFT status.
     *
     * @throws DomainException When the code already exists.
     */
    public function create(
        ProjectTypeCode $code,
        ProjectTypeName $name,
        ProjectTypeDescription $description,
    ): ProjectType {
        if ($this->projectTypeRepository->findByCode($code) !== null) {
            throw new DomainException(
                sprintf(
                    'Project type code "%s" already exists.',
                    $code->getValue()
                )
            );
        }

        $projectType = ProjectType::create(
            $code,
            $name,
            $description
        );

        $this->projectTypeRepository->save($projectType);

        return $projectType;
    }

    /**
     * Retrieves a project type by its identifier.
     *
     * @throws DomainException When the project type does not exist.
     */
    public function getById(string $id): ProjectType
    {
        $this->assertValidIdentifier($id);

        return $this->getRequiredProjectType($id);
    }

    /**
     * Retrieves a project type by its stable code.
     */
    public function getByCode(ProjectTypeCode $code): ?ProjectType
    {
        return $this->projectTypeRepository->findByCode($code);
    }

    /**
     * Lists all project types.
     *
     * @return list<ProjectType>
     */
    public function listAll(): array
    {
        return $this->projectTypeRepository->findAllOrdered();
    }

    /**
     * Lists project types that can be selected by new projects.
     *
     * @return list<ProjectType>
     */
    public function listSelectable(): array
    {
        return $this->projectTypeRepository->findAllSelectable();
    }

    /**
     * Renames an existing project type.
     *
     * @throws DomainException When the project type does not exist
     *                         or its lifecycle status prevents editing.
     */
    public function rename(string $id, ProjectTypeName $name): void
    {
        $projectType = $this->getRequiredProjectType($id);

        $projectType->rename($name);

        $this->projectTypeRepository->save($projectType);
    }

    /**
     * Changes the description of an existing project type.
     *
     * @throws DomainException When the project type does not exist
     *                         or its lifecycle status prevents editing.
     */
    public function changeDescription(
        string $id,
        ProjectTypeDescription $description,
    ): void {
        $projectType = $this->getRequiredProjectType($id);

        $projectType->changeDescription($description);

        $this->projectTypeRepository->save($projectType);
    }

    /**
     * Activates a draft project type.
     *
     * @throws DomainException When the project type does not exist
     *                         or cannot be activated.
     */
    public function activate(string $id): void
    {
        $projectType = $this->getRequiredProjectType($id);

        $projectType->activate();

        $this->projectTypeRepository->save($projectType);
    }

    /**
     * Deprecates an active project type.
     *
     * @throws DomainException When the project type does not exist
     *                         or cannot be deprecated.
     */
    public function deprecate(string $id): void
    {
        $projectType = $this->getRequiredProjectType($id);

        $projectType->deprecate();

        $this->projectTypeRepository->save($projectType);
    }

    /**
     * Archives a draft or deprecated project type.
     *
     * @throws DomainException When the project type does not exist
     *                         or cannot be archived.
     */
    public function archive(string $id): void
    {
        $projectType = $this->getRequiredProjectType($id);

        $projectType->archive();

        $this->projectTypeRepository->save($projectType);
    }

    /**
     * Ensures that an identifier is a valid UUID.
     *
     * @throws DomainException When the identifier is invalid.
     */
    private function assertValidIdentifier(string $id): void
    {
        if (!\Symfony\Component\Uid\Uuid::isValid($id)) {
            throw new DomainException('Invalid project type identifier.');
        }
    }

    /**
     * Retrieves an existing project type.
     *
     * @throws DomainException When the project type does not exist.
     */
    private function getRequiredProjectType(string $id): ProjectType
    {
        $this->assertValidIdentifier($id);

        return $this->projectTypeRepository->findById($id)
            ?? throw new DomainException(
                sprintf('Project type "%s" was not found.', $id)
            );
    }
}
