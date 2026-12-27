<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Entity;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

/**
 * Represents a category used to organize feature definitions.
 *
 * Categories support a hierarchical structure through an optional
 * parent category. Each category can contain multiple feature
 * definitions and child categories.
 *
 * Categories are deactivated instead of deleted when they are no
 * longer intended for new catalog entries. This preserves historical
 * relationships and prevents accidental loss of catalog information.
 *
 * Security and integrity considerations:
 * - Category codes are normalized and validated.
 * - Category names cannot be empty.
 * - A category cannot be its own parent.
 * - Circular parent relationships are rejected.
 * - Inactive categories cannot receive new feature definitions.
 */
#[ORM\Entity]
#[ORM\Table(name: 'feature_category')]
#[ORM\Index(name: 'idx_feature_category_parent_active', columns: ['parent_id', 'is_active'])]
#[ORM\Index(name: 'idx_feature_category_position', columns: ['position'])]
#[ORM\UniqueConstraint(name: 'uniq_feature_category_code', columns: ['code'])]
#[ORM\HasLifecycleCallbacks]
class FeatureCategory
{
    /**
     * Unique category identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    /**
     * Stable category code used by application logic and integrations.
     */
    #[ORM\Column(length: 80)]
    private string $code;

    /**
     * Human-readable category name.
     */
    #[ORM\Column(length: 160)]
    private string $name;

    /**
     * Optional category description.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /**
     * Optional parent category for hierarchical organization.
     */
    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'children')]
    #[ORM\JoinColumn(
        name: 'parent_id',
        referencedColumnName: 'id',
        nullable: true,
        onDelete: 'RESTRICT'
    )]
    private ?self $parent = null;

    /**
     * Child categories belonging to this category.
     *
     * @var Collection<int, FeatureCategory>
     */
    #[ORM\OneToMany(
        mappedBy: 'parent',
        targetEntity: self::class
    )]
    private Collection $children;

    /**
     * Feature definitions organized under this category.
     *
     * @var Collection<int, FeatureDefinition>
     */
    #[ORM\OneToMany(
        mappedBy: 'category',
        targetEntity: FeatureDefinition::class
    )]
    private Collection $featureDefinitions;

    /**
     * Position used to order categories in administrative interfaces.
     */
    #[ORM\Column(type: 'integer')]
    private int $position = 0;

    /**
     * Indicates whether this category is available for new catalog entries.
     */
    #[ORM\Column(name: 'is_active', type: 'boolean')]
    private bool $isActive = true;

    /**
     * Date and time when the category was created.
     */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /**
     * Date and time when the category was last modified.
     */
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates a feature category.
     *
     * @param string $code Stable category identifier.
     * @param string $name Human-readable category name.
     * @param string|null $description Optional category description.
     * @param FeatureCategory|null $parent Optional parent category.
     * @param int $position Display position.
     *
     * @throws InvalidArgumentException If supplied values are invalid,
     *                                  the parent is inactive, or the
     *                                  hierarchy would become circular.
     */
    public function __construct(
        string $code,
        string $name,
        ?string $description = null,
        ?self $parent = null,
        int $position = 0,
    ) {
        $this->id = Uuid::v4()->toRfc4122();

        $this->children = new ArrayCollection();
        $this->featureDefinitions = new ArrayCollection();

        $this->code = self::normalizeCode($code);
        $this->name = self::normalizeName($name);
        $this->description = self::normalizeDescription($description);
        $this->position = self::validatePosition($position);

        if ($parent !== null) {
            $this->changeParent($parent);
        }

        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Returns the unique category identifier.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the stable category code.
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * Returns the human-readable category name.
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Returns the optional category description.
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Returns the parent category, if one exists.
     */
    public function getParent(): ?self
    {
        return $this->parent;
    }

    /**
     * Returns the child categories.
     *
     * @return Collection<int, FeatureCategory>
     */
    public function getChildren(): Collection
    {
        return $this->children;
    }

    /**
     * Returns the feature definitions belonging to this category.
     *
     * @return Collection<int, FeatureDefinition>
     */
    public function getFeatureDefinitions(): Collection
    {
        return $this->featureDefinitions;
    }

    /**
     * Returns the category display position.
     */
    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * Indicates whether the category is active.
     */
    public function isActive(): bool
    {
        return $this->isActive;
    }

    /**
     * Returns the category creation timestamp.
     */
    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the category modification timestamp.
     */
    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Changes the category name.
     */
    public function rename(string $name): void
    {
        $normalizedName = self::normalizeName($name);

        if ($this->name !== $normalizedName) {
            $this->name = $normalizedName;
            $this->touch();
        }
    }

    /**
     * Changes the category description.
     */
    public function updateDescription(?string $description): void
    {
        $normalizedDescription = self::normalizeDescription($description);

        if ($this->description !== $normalizedDescription) {
            $this->description = $normalizedDescription;
            $this->touch();
        }
    }

    /**
     * Changes the category display position.
     */
    public function changePosition(int $position): void
    {
        $position = self::validatePosition($position);

        if ($this->position !== $position) {
            $this->position = $position;
            $this->touch();
        }
    }

    /**
     * Changes the category parent.
     *
     * The method prevents direct and indirect circular relationships.
     *
     * @throws InvalidArgumentException If the parent is inactive,
     *                                  is this category, or would
     *                                  create a circular hierarchy.
     */
    public function changeParent(?self $parent): void
    {
        if ($parent === $this) {
            throw new InvalidArgumentException(
                'A feature category cannot be its own parent.'
            );
        }

        if ($parent !== null) {
            if (!$parent->isActive()) {
                throw new InvalidArgumentException(
                    'An inactive category cannot be used as a parent.'
                );
            }

            $ancestor = $parent;

            while ($ancestor !== null) {
                if ($ancestor === $this) {
                    throw new InvalidArgumentException(
                        'The category hierarchy cannot contain circular relationships.'
                    );
                }

                $ancestor = $ancestor->getParent();
            }
        }

        if ($this->parent === $parent) {
            return;
        }

        $previousParent = $this->parent;

        if ($previousParent !== null) {
            $previousParent->children->removeElement($this);
        }

        $this->parent = $parent;

        if ($parent !== null && !$parent->children->contains($this)) {
            $parent->children->add($this);
        }

        $this->touch();
    }

    /**
     * Associates a feature definition with this category.
     *
     * The owning association is maintained by FeatureDefinition.
     */
    public function addFeatureDefinition(FeatureDefinition $feature): void
    {
        if (!$this->isActive) {
            throw new InvalidArgumentException(
                'An inactive category cannot receive new feature definitions.'
            );
        }

        if (!$this->featureDefinitions->contains($feature)) {
            $this->featureDefinitions->add($feature);
        }
    }

    /**
     * Removes a feature definition from the in-memory collection.
     *
     * The owning association is maintained by FeatureDefinition.
     */
    public function removeFeatureDefinition(FeatureDefinition $feature): void
    {
        $this->featureDefinitions->removeElement($feature);
    }

    /**
     * Activates the category.
     */
    public function activate(): void
    {
        if ($this->isActive) {
            return;
        }

        if ($this->parent !== null && !$this->parent->isActive()) {
            throw new InvalidArgumentException(
                'A category cannot be activated while its parent is inactive.'
            );
        }

        $this->isActive = true;
        $this->touch();
    }

    /**
     * Deactivates the category without deleting historical information.
     */
    public function deactivate(): void
    {
        if (!$this->isActive) {
            return;
        }

        if (!$this->children->isEmpty()) {
            foreach ($this->children as $child) {
                if ($child->isActive()) {
                    throw new InvalidArgumentException(
                        'A category with active child categories cannot be deactivated.'
                    );
                }
            }
        }

        foreach ($this->featureDefinitions as $feature) {
            if ($feature->getLifecycleStatus()->isSelectable()) {
                throw new InvalidArgumentException(
                    'A category with active feature definitions cannot be deactivated.'
                );
            }
        }

        $this->isActive = false;
        $this->touch();
    }

    /**
     * Normalizes and validates a category code.
     */
    private static function normalizeCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if (
            $code === ''
            || mb_strlen($code) > 80
            || preg_match('/^[A-Z][A-Z0-9_]*$/', $code) !== 1
        ) {
            throw new InvalidArgumentException(
                'Category code must start with a letter and contain only letters, numbers and underscores, with a maximum of 80 characters.'
            );
        }

        return $code;
    }

    /**
     * Normalizes and validates a category name.
     */
    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 160) {
            throw new InvalidArgumentException(
                'Category name must contain between 1 and 160 characters.'
            );
        }

        return $name;
    }

    /**
     * Normalizes an optional category description.
     */
    private static function normalizeDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $description = trim($description);

        if ($description === '') {
            return null;
        }

        if (mb_strlen($description) > 10000) {
            throw new InvalidArgumentException(
                'Category description cannot exceed 10000 characters.'
            );
        }

        return $description;
    }

    /**
     * Validates a category display position.
     */
    private static function validatePosition(int $position): int
    {
        if ($position < 0) {
            throw new InvalidArgumentException(
                'Category position cannot be negative.'
            );
        }

        return $position;
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    /**
     * Automatically updates the modification timestamp before Doctrine updates.
     */
    #[ORM\PreUpdate]
    public function updateTimestamp(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
