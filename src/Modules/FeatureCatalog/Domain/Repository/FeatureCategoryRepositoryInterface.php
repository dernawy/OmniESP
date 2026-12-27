<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Repository;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;

/**
 * Defines persistence operations for feature categories.
 *
 * Domain and application services depend on this interface rather than
 * directly on Doctrine.
 */
interface FeatureCategoryRepositoryInterface
{
    /**
     * Finds a category by its identifier.
     */
    public function findById(string $id): ?FeatureCategory;

    /**
     * Finds a category by its unique code.
     */
    public function findByCode(string $code): ?FeatureCategory;

    /**
     * Returns all categories ordered by their configured position.
     *
     * @return list<FeatureCategory>
     */
    public function findAllOrdered(): array;

    /**
     * Persists a category.
     */
    public function save(FeatureCategory $category): void;

    /**
     * Removes a category.
     */
    public function remove(FeatureCategory $category): void;
}
