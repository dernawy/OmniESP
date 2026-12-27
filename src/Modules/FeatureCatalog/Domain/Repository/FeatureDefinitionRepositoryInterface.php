<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Repository;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;

/**
 * Defines persistence operations for feature definitions.
 */
interface FeatureDefinitionRepositoryInterface
{
    /**
     * Finds a feature definition by its identifier.
     */
    public function findById(string $id): ?FeatureDefinition;

    /**
     * Finds a feature definition by its unique code.
     */
    public function findByCode(string $code): ?FeatureDefinition;

    /**
     * Returns feature definitions belonging to a category.
     *
     * @return list<FeatureDefinition>
     */
    public function findByCategory(FeatureCategory $category): array;

    /**
     * Returns all feature definitions ordered by name.
     *
     * @return list<FeatureDefinition>
     */
    public function findAllOrdered(): array;

    /**
     * Persists a feature definition.
     */
    public function save(FeatureDefinition $feature): void;

    /**
     * Removes a feature definition.
     */
    public function remove(FeatureDefinition $feature): void;
}
