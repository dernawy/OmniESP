<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Contract;

/**
 * Resolves FeatureCatalog parameter identifiers to stable parameter codes.
 */
interface FeatureParameterCodeResolverInterface
{
    /**
     * Resolves a parameter definition identifier.
     *
     * @throws \DomainException When the parameter definition does not exist.
     */
    public function resolveCode(string $parameterDefinitionId): string;
}
