<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Service;

use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use App\Modules\Project\Application\Contract\ProjectTypeReferenceValidatorInterface;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\ProjectDraft;
use App\Modules\Project\Domain\Entity\ProjectStructureNode;
use App\Modules\Project\Domain\Enum\ProjectStructureNodeType;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;

/**
 * Coordinates working-draft creation and modifications.
 */
final readonly class ProjectDraftManagementService
{
    public function __construct(private ProjectRepositoryInterface $projectRepository, private ProjectTypeReferenceValidatorInterface $typeValidator, private ProjectTransactionInterface $transaction) {
    }

    /**
     * Starts a new draft for an active project.
     */
    public function startDraft(string $projectId): ProjectDraft
    {
        return $this->transaction->transactional(function () use ($projectId): ProjectDraft {

                $project = $this->getProject($projectId);
                $draft = $project->startDraft();

                $this->projectRepository->save($project);

                return $draft;
            }
        );
    }

    /**
     * Changes the project name in its current draft.
     */
    public function rename(string $projectId, string $name): void
    {
        $this->mutateDraft($projectId, static fn (ProjectDraft $draft) => $draft->rename(new ProjectName($name)));
    }

    /**
     * Changes the project description in its current draft.
     */
    public function changeDescription(string $projectId, ?string $description): void {

        $this->mutateDraft($projectId, static fn (ProjectDraft $draft) => $draft->changeDescription(new ProjectDescription($description)));
    }

    /**
     * Changes the project type in its current draft.
     */
    public function changeType(string $projectId, string $typeCode): void
    {
        $normalizedCode = new ProjectTypeCode($typeCode);

        $this->typeValidator->assertSelectable($normalizedCode->value());

        $this->mutateDraft(
            $projectId,
            static fn (ProjectDraft $draft) => $draft->changeType($normalizedCode)
        );
    }

    /**
     * Replaces the project metadata in its current draft.
     *
     * @param array<string,mixed> $metadata
     */
    public function changeMetadata(string $projectId, array $metadata): void
    {
        $value = new ProjectMetadata($metadata);

        $this->mutateDraft($projectId, static fn (ProjectDraft $draft) => $draft->changeMetadata($value));
    }

    /**
     * Adds a top-level organizational structure node.
     */
    public function addRootNode(string $projectId, string $name, ProjectStructureNodeType $type = ProjectStructureNodeType::GROUP, ?string $description = null, int $position = 0): ProjectStructureNode {

        $node = new ProjectStructureNode($name, $type, $description, $position);

        $this->mutateDraft($projectId, static fn (ProjectDraft $draft) => $draft->addRootNode($node));

        return $node;
    }

    /**
     * Adds a child to an existing structure node.
     */
    public function addChildNode(string $projectId, string $parentNodeId, string $name, ProjectStructureNodeType $type = ProjectStructureNodeType::GROUP, ?string $description = null, int $position = 0): ProjectStructureNode {

        $child = new ProjectStructureNode($name, $type, $description, $position);

        $this->mutateDraft($projectId, static fn (ProjectDraft $draft) => $draft->addChildNode($parentNodeId, $child));

        return $child;
    }

    /**
     * Renames a structure node.
     */
    public function renameStructureNode(string $projectId, string $nodeId, string $name): void {

        $this->mutateDraft($projectId, static fn (ProjectDraft $draft) => $draft->renameStructureNode($nodeId, $name));
    }

    /**
     * Removes a root structure node.
     */
    public function removeRootNode(string $projectId, string $nodeId): void {

        $this->mutateDraft(
            $projectId,
            static function (ProjectDraft $draft) use ($nodeId): void {
                $node = $draft->findStructureNode($nodeId);

                if ($node === null || $node->getParent() !== null) {
                    throw new ProjectDomainException('The specified node is not a root node of this draft.');
                }

                $draft->removeRootNode($node);
            }
        );
    }

    /**
     * Removes a child from a parent structure node.
     */
    public function removeChildNode(string $projectId, string $parentNodeId, string $childNodeId): void {
        $this->mutateDraft($projectId, static fn (ProjectDraft $draft) => $draft->removeChildNode($parentNodeId, $childNodeId));
    }

    /**
     * Discards the current working draft.
     */
    public function discardDraft(string $projectId): void
    {
        $this->transaction->transactional(
            function () use ($projectId): void {
                $project = $this->getProject($projectId);
                $project->discardCurrentDraft();

                $this->projectRepository->save($project);
            }
        );
    }

    /**
     * Loads a project or throws when it does not exist.
     */
    private function getProject(string $projectId): Project
    {
        $project = $this->projectRepository->findById($projectId);

        if ($project === null) {
            throw new ProjectDomainException('The requested project does not exist.');
        }

        return $project;
    }

    /**
     * Applies a controlled mutation to the current draft and persists
     * the owning project aggregate.
     *
     * @param callable(ProjectDraft): void $operation
     */
    private function mutateDraft(string $projectId, callable $operation): void
    {
        $this->transaction->transactional(function () use ($projectId, $operation): void {

                $project = $this->getProject($projectId);
                $draft = $project->getCurrentDraft();

                if ($draft === null) {
                    throw new ProjectDomainException('The project does not have a working draft.');
                }

                $operation($draft);

                $this->projectRepository->save($project);
            }
        );
    }
}
