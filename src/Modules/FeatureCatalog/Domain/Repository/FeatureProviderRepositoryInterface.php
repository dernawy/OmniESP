<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Repository;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureProvider;

/**
 * Defines persistence operations for feature providers.
 */
interface FeatureProviderRepositoryInterface
{
    /**
     * Finds a provider by its identifier.
     */
    public function findById(string $id): ?FeatureProvider;

    /**
     * Finds a provider by its feature and provider code.
     */
    public function findByFeatureAndCode(FeatureDefinition $feature, string $code): ?FeatureProvider;

    /**
     * Returns providers registered for a feature.
     *
     * @return list<FeatureProvider>
     */
    public function findByFeature(FeatureDefinition $feature): array;

    /**
     * Returns providers registered for a feature and platform.
     *
     * @return list<FeatureProvider>
     */
    public function findByFeatureAndPlatform(FeatureDefinition $feature, string $platformCode): array;

    /**
     * Persists a provider.
     */
    public function save(FeatureProvider $provider): void;

    /**
     * Removes a provider.
     */
    public function remove(FeatureProvider $provider): void;
}
