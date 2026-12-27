<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Contract;

/**
 * Resolves a FeatureCatalog definition identifier to its stable feature code.
 *
 * Project uses this contract without depending directly on FeatureCatalog
 * persistence or Doctrine entities.
 */
interface FeatureDefinitionCodeResolverInterface
{
    /**
     * Resolves the stable code of a feature definition.
     *
     * @throws \DomainException When the feature definition does not exist.
     */
    public function resolveCode(string $featureDefinitionId): string;
}
