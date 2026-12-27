<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Repository;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDependency;

/**
 * Defines persistence operations for feature dependencies.
 */
interface FeatureDependencyRepositoryInterface
{
    /**
     * Finds a dependency by its identifier.
     */
    public function findById(string $id): ?FeatureDependency;

    /**
     * Finds the relationship between a source and target feature.
     */
    public function findBetweenFeatures(FeatureDefinition $source, FeatureDefinition $target): ?FeatureDependency;

    /**
     * Returns all dependencies declared by a feature.
     *
     * @return list<FeatureDependency>
     */
    public function findBySourceFeature(FeatureDefinition $feature): array;

    /**
     * Returns all dependencies targeting a feature.
     *
     * @return list<FeatureDependency>
     */
    public function findByTargetFeature(FeatureDefinition $feature): array;

    /**
     * Returns all dependency relationships.
     *
     * @return list<FeatureDependency>
     */
    public function findAllOrdered(): array;

    /**
     * Persists a dependency.
     */
    public function save(FeatureDependency $dependency): void;

    /**
     * Removes a dependency.
     */
    public function remove(FeatureDependency $dependency): void;
}
