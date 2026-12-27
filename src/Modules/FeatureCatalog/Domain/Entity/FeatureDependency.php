<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Entity;

use App\Modules\FeatureCatalog\Domain\Enum\FeatureDependencyType;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

/**
 * Represents a dependency or compatibility relationship between two features.
 *
 * The source feature declares a relationship with the target feature.
 *
 * Examples:
 * - Internet Radio requires Network Connectivity.
 * - Internet Radio is incompatible with another feature in a particular
 *   implementation scenario.
 * - MP3 Player recommends Display Management.
 *
 * This entity belongs to the FeatureCatalog module. It does not represent
 * project-specific feature assignments.
 */
#[ORM\Entity]
#[ORM\Table(name: 'feature_dependency')]
#[ORM\Index(name: 'idx_feature_dependency_source', columns: ['source_feature_id'])]
#[ORM\Index(name: 'idx_feature_dependency_target', columns: ['target_feature_id'])]
#[ORM\Index(name: 'idx_feature_dependency_type', columns: ['dependency_type'])]
#[ORM\UniqueConstraint(name: 'uniq_feature_dependency_source_target', columns: ['source_feature_id', 'target_feature_id'])]
class FeatureDependency
{
    /**
     * Database-generated identity.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    private ?string $id = null;

    /**
     * Feature declaring the dependency.
     */
    #[ORM\ManyToOne(targetEntity: FeatureDefinition::class)]
    #[ORM\JoinColumn(name: 'source_feature_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private FeatureDefinition $sourceFeature;

    /**
     * Feature targeted by the dependency.
     */
    #[ORM\ManyToOne(targetEntity: FeatureDefinition::class)]
    #[ORM\JoinColumn(name: 'target_feature_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private FeatureDefinition $targetFeature;

    /**
     * Relationship type.
     */
    #[ORM\Column(name: 'dependency_type', type: 'string', length: 20, enumType: FeatureDependencyType::class)]
    private FeatureDependencyType $type;

    /**
     * Optional explanation of the relationship.
     */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description = null;

    /**
     * Creation timestamp.
     */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /**
     * Last modification timestamp.
     */
    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /**
     * Creates a feature dependency.
     *
     * A feature cannot depend on itself.
     *
     * @throws InvalidArgumentException When the relationship is invalid.
     */
    public function __construct(FeatureDefinition $sourceFeature, FeatureDefinition $targetFeature, FeatureDependencyType $type, ?string $description = null) {

        if ($sourceFeature->getCode() === $targetFeature->getCode()) {
            throw new InvalidArgumentException('A feature cannot have a dependency on itself.');
        }

        $this->sourceFeature = $sourceFeature;
        $this->targetFeature = $targetFeature;
        $this->type = $type;

        $this->changeDescription($description);

        $now = new \DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Returns the dependency identifier.
     */
    public function getId(): ?string
    {
        return $this->id;
    }

    /**
     * Returns the source feature.
     */
    public function getSourceFeature(): FeatureDefinition
    {
        return $this->sourceFeature;
    }

    /**
     * Returns the target feature.
     */
    public function getTargetFeature(): FeatureDefinition
    {
        return $this->targetFeature;
    }

    /**
     * Returns the dependency type.
     */
    public function getType(): FeatureDependencyType
    {
        return $this->type;
    }

    /**
     * Returns the optional relationship description.
     */
    public function getDescription(): ?string
    {
        return $this->description;
    }

    /**
     * Returns the creation timestamp.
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
     * Changes the relationship type.
     */
    public function changeType(FeatureDependencyType $type): void
    {
        if ($this->type === $type) {
            return;
        }

        $this->type = $type;
        $this->touch();
    }

    /**
     * Changes the optional relationship description.
     *
     * @throws InvalidArgumentException When the description is too long.
     */
    public function changeDescription(?string $description): void
    {
        $description = $description !== null ? trim($description) : null;

        if ($description === '') {
            $description = null;
        }

        if ($description !== null && mb_strlen($description) > 2000) {
            throw new InvalidArgumentException('The dependency description cannot exceed 2000 characters.');
        }

        if ($this->description === $description) {
            return;
        }

        $this->description = $description;
        $this->touch();
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
