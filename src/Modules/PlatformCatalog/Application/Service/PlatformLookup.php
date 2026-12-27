<?php

declare(strict_types=1);

namespace App\Modules\PlatformCatalog\Application\Service;

use App\Modules\PlatformCatalog\Domain\Repository\PlatformDefinitionRepositoryInterface;

final readonly class PlatformLookup implements \App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface
{
    public function __construct(private PlatformDefinitionRepositoryInterface $platformRepository,) {
    }

    public function exists(string $platformCode): bool
    {
        $normalizedCode = $this->normalizePlatformCode($platformCode);

        if ($normalizedCode === null) {
            return false;
        }

        return $this->platformRepository->findByCode($normalizedCode) !== null;
    }

    public function isSelectable(string $platformCode): bool
    {
        $normalizedCode = $this->normalizePlatformCode($platformCode);

        if ($normalizedCode === null) {
            return false;
        }

        $platform = $this->platformRepository->findByCode($normalizedCode);

        return $platform !== null && $platform->getStatus()->isSelectable();
    }

    private function normalizePlatformCode(string $platformCode): ?string
    {
        $normalizedCode = strtoupper(trim($platformCode));

        if (!preg_match('/^[A-Z][A-Z0-9_]{1,99}$/D', $normalizedCode)) {
            return null;
        }

        return $normalizedCode;
    }
}
