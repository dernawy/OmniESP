<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Integration\FeatureCatalog;

use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\Project\Application\Contract\FeatureDefinitionCodeResolverInterface;

/**
 * Resolves stable feature codes through the FeatureCatalog repository contract.
 */
final readonly class FeatureDefinitionCodeResolver implements FeatureDefinitionCodeResolverInterface
{
    public function __construct(private FeatureDefinitionRepositoryInterface $featureRepository,) {
    }

    /**
     * Resolves a feature definition ID to its normalized stable code.
     */
    public function resolveCode(string $featureDefinitionId): string
    {
        $feature = $this->featureRepository->findById($featureDefinitionId);

        if ($feature === null) {
            throw new \DomainException(sprintf('Feature definition "%s" does not exist.', $featureDefinitionId,),);
        }

        return $feature->getCode();
    }
}
