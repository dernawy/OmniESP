<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Enum\ProjectDraftStatus;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use Symfony\Component\Uid\Uuid;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Represents a mutable working copy of a project.
 *
 * A draft belongs to exactly one project. It stores proposed project details
 * and an organizational tree of structure nodes.
 *
 * It does not own feature configurations, hardware entities, or device
 * lifecycles. Those responsibilities remain with their respective modules.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_drafts')]
#[ORM\Index(name: 'idx_project_draft_project', columns: ['project_id'])]
#[ORM\Index(name: 'idx_project_draft_status', columns: ['status'])]
class ProjectDraft
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', length: 36)]
    private string $id;

    #[ORM\Column(name: 'project_id', type: 'guid', length: 36)]
    private string $projectId;

    #[ORM\Column(type: 'project_name', length: 120)]
    private ProjectName $name;

    #[ORM\Column(name: 'description', type: 'project_description', length: 2000, nullable: true)]
    private ProjectDescription $description;

    #[ORM\Column(name: 'type_code', type: 'project_type_code', length: 64)]
    private ProjectTypeCode $typeCode;

    #[ORM\Column(type: 'project_metadata')]
    private ProjectMetadata $metadata;

    #[ORM\Column(type: 'string', length: 20, enumType: ProjectDraftStatus::class)]
    private ProjectDraftStatus $status;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /**
     * Root nodes belonging to this draft.
     *
     * @var Collection<int, ProjectStructureNode>
     */
    #[ORM\OneToMany(targetEntity: ProjectStructureNode::class, mappedBy: 'draft', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $rootNodes;

    /**
     * Creates a new project draft.
     *
     * @param string             $projectId   Owning project UUID.
     * @param ProjectName        $name        Draft project name.
     * @param ProjectDescription $description Draft description.
     * @param ProjectTypeCode    $typeCode    Draft project type.
     * @param ProjectMetadata    $metadata    Draft metadata.
     */
    public function __construct(string $projectId, ProjectName $name, ProjectDescription $description, ProjectTypeCode $typeCode, ProjectMetadata $metadata) {
        $this->id = Uuid::v7()->toRfc4122();
        $this->projectId = $projectId;
        $this->name = $name;
        $this->description = $description;
        $this->typeCode = $typeCode;
        $this->metadata = $metadata;
        $this->status = ProjectDraftStatus::ACTIVE;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->rootNodes = new ArrayCollection();
    }

    /**
     * Returns the draft UUID.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the owning project UUID.
     */
    public function getProjectId(): string
    {
        return $this->projectId;
    }

    /**
     * Returns the draft project name.
     */
    public function getName(): ProjectName
    {
        return $this->name;
    }

    /**
     * Returns the draft description.
     */
    public function getDescription(): ProjectDescription
    {
        return $this->description;
    }

    /**
     * Returns the draft project type code.
     */
    public function getTypeCode(): ProjectTypeCode
    {
        return $this->typeCode;
    }

    /**
     * Returns the draft metadata.
     */
    public function getMetadata(): ProjectMetadata
    {
        return $this->metadata;
    }

    /**
     * Returns the draft lifecycle status.
     */
    public function getStatus(): ProjectDraftStatus
    {
        return $this->status;
    }

    /**
     * Returns the draft creation timestamp.
     */
    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the last modification timestamp.
     */
    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Returns only the root nodes of this draft.
     *
     * Nested nodes are excluded even though they belong to the same
     * underlying Doctrine collection.
     *
     * @return list<ProjectStructureNode>
     */
    public function getRootNodes(): array
    {
        $rootNodes = array_filter($this->rootNodes->toArray(), static fn (ProjectStructureNode $node): bool => $node->getParent() === null);

        return array_values($rootNodes);
    }

    /**
     * Changes the draft project name.
     */
    public function rename(ProjectName $name): void
    {
        $this->assertEditable();

        $this->name = $name;
        $this->touch();
    }

    /**
     * Changes the draft description.
     */
    public function changeDescription(ProjectDescription $description): void
    {
        $this->assertEditable();

        $this->description = $description;
        $this->touch();
    }

    /**
     * Changes the draft project type.
     */
    public function changeType(ProjectTypeCode $typeCode): void
    {
        $this->assertEditable();

        $this->typeCode = $typeCode;
        $this->touch();
    }

    /**
     * Replaces the draft metadata.
     */
    public function changeMetadata(ProjectMetadata $metadata): void
    {
        $this->assertEditable();

        $this->metadata = $metadata;
        $this->touch();
    }

    /**
     * Adds a top-level structure node to the draft.
     *
     * Nodes that already have a parent cannot be added as root nodes.
     *
     * @throws ProjectDomainException When the draft is not editable or
     *                                the node already has a parent.
     */
    public function addRootNode(ProjectStructureNode $node): void
    {
        $this->assertEditable();

        if ($node->getParent() !== null) {
            throw new ProjectDomainException('A structure node with a parent cannot be added as a root node.');
        }

        foreach ($this->rootNodes as $existingNode) {

            if ($existingNode->getId() === $node->getId()) {
                return;
            }
        }

        $node->attachToDraft($this);

        $this->addNodeAndDescendantsToCollection($node);
        $this->touch();
    }

    /**
     * Removes a root node and its complete subtree from the draft.
     *
     * @throws ProjectDomainException If the supplied node is not a root node
     *                                belonging to this draft.
     */
    public function removeRootNode(ProjectStructureNode $node): void
    {
        $this->assertEditable();

        if (!$this->rootNodes->contains($node) || $node->getParent() !== null) {
            throw new ProjectDomainException('The supplied node is not a root node of this draft.');
        }

        $this->removeNodeAndDescendantsFromCollection($node);
        $node->detachFromDraft();
        $this->touch();
    }

    /**
     * Finds a structure node anywhere in the draft tree.
     */
    public function findStructureNode(string $nodeId): ?ProjectStructureNode
    {
        foreach ($this->rootNodes as $rootNode) {
            $found = $this->findNodeRecursively($rootNode, $nodeId);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Adds a child node to an existing structure node.
     *
     * The parent must already belong to this draft.
     *
     * @throws ProjectDomainException When the draft is not editable or the
     *                                parent does not belong to this draft.
     */
    public function addChildNode(string $parentNodeId, ProjectStructureNode $child): void {
        $this->assertEditable();

        $parent = $this->findStructureNode($parentNodeId);

        if ($parent === null) {
            throw new ProjectDomainException('The specified parent node does not belong to this draft.');
        }

        $parent->addChild($child);
        $child->attachToDraft($this);
        $this->addNodeAndDescendantsToCollection($child);
        $this->touch();
    }

    /**
     * Removes a child structure node and all its descendants from this draft.
     *
     * The removed subtree is detached from the draft and can no longer be
     * discovered through the draft's structure-node collection.
     *
     * @param string $parentNodeId The identifier of the parent node.
     * @param string $childNodeId The identifier of the child node to remove.
     *
     * @throws ProjectDomainException If the draft is not editable, the parent
     *                                does not exist, or the child is not found.
     */
    public function removeChildNode(string $parentNodeId, string $childNodeId): void {

        $this->assertEditable();

        $parent = $this->findStructureNode($parentNodeId);

        if ($parent === null) {
            throw new ProjectDomainException(sprintf('Structure node "%s" was not found.', $parentNodeId));
        }

        $child = null;

        foreach ($parent->getChildren() as $candidate) {

            if ($candidate->getId() === $childNodeId) {
                $child = $candidate;
                break;
            }
        }

        if ($child === null) {
            throw new ProjectDomainException(sprintf('Child structure node "%s" was not found under parent "%s".', $childNodeId, $parentNodeId));
        }

        // Remove the complete subtree from the draft collection first.
        $this->removeNodeAndDescendantsFromCollection($child);

        // Remove the parent-child relationship.
        $parent->removeChild($child);

        // Detach the removed subtree from this draft.
        $child->detachFromDraft();

        $this->touch();
    }

    /**
     * Renames a structure node belonging to this draft.
     *
     * @throws ProjectDomainException When the draft or node is invalid.
     */
    public function renameStructureNode(string $nodeId, string $name): void
    {
        $this->assertEditable();

        $node = $this->findStructureNode($nodeId);

        if ($node === null) {
            throw new ProjectDomainException('The specified structure node does not belong to this draft.');
        }

        $node->rename($name);
        $this->touch();
    }

    /**
     * Adds a node and all its descendants to the draft's Doctrine collection.
     *
     * @param ProjectStructureNode $node Root of the subtree to register.
     */
    private function addNodeAndDescendantsToCollection(ProjectStructureNode $node,): void {

        if (!$this->rootNodes->contains($node)) {
            $this->rootNodes->add($node);
        }

        foreach ($node->getChildren() as $child) {
            $this->addNodeAndDescendantsToCollection($child);
        }
    }

    /**
     * Removes a structure node and all its descendants from the draft collection.
     *
     * This method only updates the draft's collection. The caller is responsible
     * for detaching the subtree from the draft after the collection is updated.
     *
     * @param ProjectStructureNode $node The root of the subtree to remove.
     */
    private function removeNodeAndDescendantsFromCollection(ProjectStructureNode $node): void {

        foreach ($node->getChildren() as $child) {
            $this->removeNodeAndDescendantsFromCollection($child);
        }

        $this->rootNodes->removeElement($node);
    }

    /**
     * Changes a structure node description.
     *
     * @throws ProjectDomainException When the draft or node is invalid.
     */
    public function changeStructureNodeDescription(string $nodeId, ?string $description): void {
        $this->assertEditable();

        $node = $this->findStructureNode($nodeId);

        if ($node === null) {
            throw new ProjectDomainException('The specified structure node does not belong to this draft.');
        }

        $node->changeDescription($description);
        $this->touch();
    }

    /**
     * Changes the display position of a structure node.
     *
     * @throws ProjectDomainException When the draft or node is invalid.
     */
    public function changeStructureNodePosition(string $nodeId, int $position): void {
        $this->assertEditable();

        $node = $this->findStructureNode($nodeId);

        if ($node === null) {
            throw new ProjectDomainException('The specified structure node does not belong to this draft.');
        }

        $node->changePosition($position);
        $this->touch();
    }

    /**
     * Discards the draft and prevents further modifications.
     *
     * Discarding is irreversible. A new draft must be created when further
     * changes are required.
     *
     * @throws ProjectDomainException When the draft is already discarded.
     */
    public function discard(): void
    {
        $this->assertEditable();

        $this->status = ProjectDraftStatus::DISCARDED;
        $this->touch();
    }

    /**
     * Determines whether the draft can still be modified.
     */
    public function isEditable(): bool
    {
        return $this->status === ProjectDraftStatus::ACTIVE;
    }

    /**
     * Ensures that the draft is editable before a mutation.
     *
     * @throws ProjectDomainException When the draft has been discarded.
     */
    public function assertEditable(): void
    {
        if (!$this->isEditable()) {
            throw new ProjectDomainException('A discarded project draft cannot be modified.');
        }
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Searches a structure tree recursively for a node identifier.
     */
    private function findNodeRecursively(ProjectStructureNode $node, string $nodeId): ?ProjectStructureNode {
        if ($node->getId() === $nodeId) {
            return $node;
        }

        foreach ($node->getChildren() as $child) {
            $found = $this->findNodeRecursively($child, $nodeId);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
