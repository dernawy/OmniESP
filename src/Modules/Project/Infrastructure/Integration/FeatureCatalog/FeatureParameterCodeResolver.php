<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Integration\FeatureCatalog;

use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use App\Modules\Project\Application\Contract\FeatureParameterCodeResolverInterface;

/**
 * Resolves stable parameter codes through the FeatureCatalog repository.
 */
final readonly class FeatureParameterCodeResolver implements FeatureParameterCodeResolverInterface
{
    public function __construct(private FeatureParameterDefinitionRepositoryInterface $parameterRepository,) {
    }

    /**
     * Resolves a parameter definition ID to its stable code.
     */
    public function resolveCode(string $parameterDefinitionId): string
    {
        $parameter = $this->parameterRepository->findById($parameterDefinitionId,);

        if ($parameter === null) {
            throw new \DomainException(sprintf('Feature parameter definition "%s" does not exist.', $parameterDefinitionId,),);
        }

        return $parameter->getCode();
    }
}
