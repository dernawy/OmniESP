<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Repository;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureParameterDefinition;

/**
 * Defines persistence operations for feature parameter definitions.
 */
interface FeatureParameterDefinitionRepositoryInterface
{
    /**
     * Finds a parameter definition by its identifier.
     */
    public function findById(string $id): ?FeatureParameterDefinition;

    /**
     * Finds a parameter by its feature and parameter code.
     */
    public function findByFeatureAndCode(FeatureDefinition $feature, string $code): ?FeatureParameterDefinition;

    /**
     * Returns all parameter definitions for a feature.
     *
     * @return list<FeatureParameterDefinition>
     */
    public function findByFeature(FeatureDefinition $feature): array;

    /**
     * Persists a parameter definition.
     */
    public function save(FeatureParameterDefinition $parameter): void;

    /**
     * Removes a parameter definition.
     */
    public function remove(FeatureParameterDefinition $parameter): void;
}
