<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureCategoryRepositoryInterface;
use InvalidArgumentException;

/**
 * Coordinates administrative operations on feature categories.
 *
 * This service performs repository-level uniqueness checks and delegates
 * category invariants, hierarchy validation, and lifecycle rules to
 * the FeatureCategory domain entity.
 */
final readonly class FeatureCategoryManagementService
{
    public function __construct(private FeatureCategoryRepositoryInterface $categoryRepository,) {
    }

    /**
     * Creates and persists a feature category.
     *
     * @param array{
     *     code: string,
     *     name: string,
     *     description?: string|null,
     *     parent?: FeatureCategory|null,
     *     position?: int,
     *     isActive?: bool
     * } $data Validated form data.
     *
     * @return FeatureCategory The newly created category.
     *
     * @throws InvalidArgumentException When the code already exists
     *                                  or domain validation fails.
     */
    public function create(array $data): FeatureCategory
    {
        $code = strtoupper(trim($data['code']));

        if ($this->categoryRepository->findByCode($code) !== null) {
            throw new InvalidArgumentException(sprintf('A feature category with code "%s" already exists.', $code));
        }

        $category = new FeatureCategory($code, $data['name'], $data['description'] ?? null, $data['parent'] ?? null, $data['position'] ?? 0,);

        if (($data['isActive'] ?? true) === false) {
            $category->deactivate();
        }

        $this->categoryRepository->save($category);

        return $category;
    }

    /**
     * Updates an existing feature category.
     *
     * The category code is intentionally immutable after creation.
     *
     * @param FeatureCategory $category Category to update.
     * @param array{
     *     name: string,
     *     description?: string|null,
     *     parent?: FeatureCategory|null,
     *     position?: int,
     *     isActive?: bool
     * } $data Validated form data.
     *
     * @throws InvalidArgumentException When a domain rule is violated.
     */
    public function update(FeatureCategory $category, array $data): void
    {
        $category->rename($data['name']);
        $category->updateDescription($data['description'] ?? null);
        $category->changePosition($data['position'] ?? 0);
        $category->changeParent($data['parent'] ?? null);

        $shouldBeActive = $data['isActive'] ?? $category->isActive();

        if ($shouldBeActive && !$category->isActive()) {
            $category->activate();
        } elseif (!$shouldBeActive && $category->isActive()) {
            $category->deactivate();
        }

        $this->categoryRepository->save($category);
    }
}
