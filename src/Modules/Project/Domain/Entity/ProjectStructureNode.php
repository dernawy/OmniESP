<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Entity;

use App\Modules\Project\Domain\Enum\ProjectStructureNodeType;
use App\Modules\Project\Domain\Exception\ProjectDomainException;
use Symfony\Component\Uid\Uuid;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Represents an organizational node in a project's working structure.
 *
 * Nodes form a tree owned by a ProjectDraft. A node can have one parent
 * and multiple children.
 *
 * The entity deliberately does not reference physical devices or hardware.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_structure_nodes')]
#[ORM\Index(name: 'idx_project_node_draft', columns: ['draft_id'])]
#[ORM\Index(name: 'idx_project_node_parent', columns: ['parent_id'])]
#[ORM\Index(name: 'idx_project_node_position', columns: ['position'])]
final class ProjectStructureNode
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', length: 36)]
    private string $id;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\ManyToOne(targetEntity: ProjectDraft::class, inversedBy: 'rootNodes')]
    #[ORM\JoinColumn(name: 'draft_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ?ProjectDraft $draft = null;

    #[ORM\Column(type: 'string', length: 20, enumType: ProjectStructureNodeType::class)]
    private ProjectStructureNodeType $type;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'children')]
    #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?self $parent = null;

    /**
     * @var list<self>
     */
    /**
     * Child nodes in this structure.
     *
     * @var Collection<int, self>
     */
    #[ORM\OneToMany(targetEntity: self::class, mappedBy: 'parent', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $children;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $position;

    /**
     * Creates a project structure node.
     *
     * @param string                     $name        Node name.
     * @param ProjectStructureNodeType   $type        Node type.
     * @param string|null                $description Optional description.
     * @param int                        $position    Display order.
     *
     * @throws ProjectDomainException When the name or position is invalid.
     */
    public function __construct(string $name, ProjectStructureNodeType $type = ProjectStructureNodeType::GROUP, ?string $description = null, int $position = 0) {
        $this->id = Uuid::v7()->toRfc4122();
        $this->rename($name);
        $this->changeDescription($description);
        $this->type = $type;
        $this->changePosition($position);
        $this->children = new ArrayCollection();
    }

    /**
     * Returns the node identifier.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the node name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Renames the node.
     *
     * @throws ProjectDomainException When the name is empty or too long.
     */
    public function rename(string $name): void
    {
        $name = trim($name);

        if ($name === '') {
            throw new \InvalidArgumentException('A structure node name cannot be empty.');
        }

        if (mb_strlen($name) > 120) {
            throw new \InvalidArgumentException('A structure node name cannot exceed 120 characters.');
        }

        $this->name = $name;
    }

    /**
     * Returns the optional node description.
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Changes the node description.
     *
     * A null or whitespace-only description is stored as null.
     * Non-null descriptions must contain valid UTF-8 and cannot
     * exceed 1,000 characters.
     *
     * @param string|null $description The new optional description.
     *
     * @throws ProjectDomainException When the description contains
     *                                invalid UTF-8 or exceeds its limit.
     */
    public function changeDescription(?string $description): void
    {
        if ($description === null) {
            $this->description = null;

            return;
        }

        $description = trim($description);

        if ($description === '') {
            $this->description = null;

            return;
        }

        if (preg_match_all('/./us', $description, $matches) === false) {
            throw new ProjectDomainException('A structure node description must contain valid UTF-8.');
        }

        $length = count($matches[0]);

        if ($length > 1000) {
            throw new ProjectDomainException('A structure node description cannot exceed 1,000 characters.');
        }

        $this->description = $description;
    }

    /**
     * Associates this node and all its descendants with a project draft.
     *
     * A structure node cannot belong to multiple drafts.
     *
     * @throws \DomainException If the node already belongs to another draft.
     */
    public function attachToDraft(ProjectDraft $draft): void
    {
        if ($this->draft !== null && $this->draft !== $draft) {
            throw new \DomainException(
                'A structure node cannot belong to multiple project drafts.'
            );
        }

        $this->draft = $draft;

        foreach ($this->children as $child) {
            $child->attachToDraft($draft);
        }
    }

    /**
     * Detaches this node and all its descendants from their project draft.
     *
     * This is used when removing a complete root-node subtree from a draft.
     */
    public function detachFromDraft(): void
    {
        $this->draft = null;

        foreach ($this->children as $child) {
            $child->detachFromDraft();
        }
    }

    /**
     * Returns the node type.
     */
    public function getType(): ProjectStructureNodeType
    {
        return $this->type;
    }

    /**
     * Returns the parent node.
     */
    public function getParent(): ?self
    {
        return $this->parent;
    }

    /**
     * Returns the child nodes ordered by their configured position.
     *
     * @return list<self>
     */
    public function getChildren(): array
    {
        return array_values($this->children->toArray());
    }

    /**
     * Returns the node's display position.
     */
    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * Changes the display position.
     *
     * @throws ProjectDomainException When the position is negative.
     */
    public function changePosition(int $position): void
    {
        if ($position < 0) {
            throw new ProjectDomainException('A structure node position cannot be negative.');
        }

        $this->position = $position;
    }

    /**
     * Adds a child node.
     *
     * A node cannot contain itself or one of its ancestors. A child already
     * attached to another parent must first be detached from that parent.
     *
     * @throws ProjectDomainException When the relationship would create
     *                                a cycle or violate parent ownership.
     */
    public function addChild(self $child): void
    {
        if ($child === $this || $this->isDescendantOf($child)) {
            throw new ProjectDomainException('A project structure node cannot contain itself or an ancestor.');
        }

        if ($child->parent !== null && $child->parent !== $this) {
            throw new ProjectDomainException('The structure node already belongs to another parent.');
        }

        if ($this->containsChild($child->id)) {
            return;
        }

        $child->parent = $this;
        $this->children->add($child);
    }

    /**
     * Removes a direct child node.
     *
     * Descendants remain attached to the removed child, preserving their
     * internal hierarchy.
     *
     * @throws ProjectDomainException When the supplied node is not a child.
     */
    public function removeChild(self $child): void
    {
        foreach ($this->children as $index => $existingChild) {
            if ($existingChild === $child) {
                $this->children->removeElement($child);
                $child->parent = null;

                return;
            }
        }

        throw new ProjectDomainException('The supplied node is not a direct child of this node.');
    }

    /**
     * Determines whether this node has a direct child with the given ID.
     */
    public function containsChild(string $childId): bool
    {
        foreach ($this->children as $child) {
            if ($child->id === $childId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determines whether this node is a descendant of another node.
     */
    private function isDescendantOf(self $node): bool
    {
        $current = $this->parent;

        while ($current !== null) {
            if ($current === $node) {
                return true;
            }

            $current = $current->parent;
        }

        return false;
    }
}
