<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectOwnerReferenceValidatorInterface;
use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Application\Contract\ProjectTypeReferenceValidatorInterface;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;

/**
 * Coordinates creation of projects and their initial working drafts.
 */
final readonly class ProjectCreationService
{
    public function __construct(private ProjectRepositoryInterface $projectRepository, private ProjectOwnerReferenceValidatorInterface $ownerValidator, private ProjectTypeReferenceValidatorInterface $typeValidator, private ProjectTransactionInterface $transaction) {
    }

    /**
     * Creates a project and its initial working draft.
     *
     * @param string $ownerId Project owner UUID.
     * @param string $name Project name.
     * @param string|null $description Optional description.
     * @param string $typeCode Project type code.
     * @param array<string,mixed> $metadata Project metadata.
     */
    public function create(string $ownerId, string $name, ?string $description, string $typeCode, array $metadata = []): Project {

        $projectName = new ProjectName($name);
        $projectDescription = new ProjectDescription($description);
        $projectTypeCode = new ProjectTypeCode($typeCode);
        $projectMetadata = new ProjectMetadata($metadata);

        $this->ownerValidator->assertCanOwnProjects($ownerId);
        $this->typeValidator->assertSelectable($projectTypeCode->value());

        return $this->transaction->transactional(function () use ($ownerId, $projectName, $projectDescription, $projectTypeCode, $projectMetadata): Project {

                $this->ownerValidator->lockOwnerForProjectCreation($ownerId);
                if ($this->projectRepository->countByOwnerId($ownerId) >= 2) {
                    throw new \DomainException('The Free plan allows up to 2 projects per user.');
                }

                $project = Project::create($ownerId, $projectName, $projectDescription, $projectTypeCode, $projectMetadata);

                $this->projectRepository->save($project);

                return $project;
            }
        );
    }
}
