<?php

declare(strict_types=1);

namespace App\Modules\PlatformCatalog\Application\Service;

use App\Modules\PlatformCatalog\Domain\Entity\PlatformDefinition;
use App\Modules\PlatformCatalog\Domain\Repository\PlatformDefinitionRepositoryInterface;

final readonly class PlatformDefinitionQuery
{
    public function __construct(private PlatformDefinitionRepositoryInterface $platformRepository,) {
    }

    /**
     * @return list<PlatformDefinition>
     */
    public function findAll(): array
    {
        return $this->platformRepository->findAll();
    }

    /**
     * @return list<PlatformDefinition>
     */
    public function findAllActive(): array
    {
        return $this->platformRepository->findAllActive();
    }

    public function findByCode(string $code): ?PlatformDefinition
    {
        return $this->platformRepository->findByCode($code);
    }
}
