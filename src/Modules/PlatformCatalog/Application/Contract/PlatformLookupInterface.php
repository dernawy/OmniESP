<?php

declare(strict_types=1);

namespace App\Modules\PlatformCatalog\Application\Contract;

interface PlatformLookupInterface
{
    /**
     * Determines whether a platform exists.
     */
    public function exists(string $platformCode): bool;

    /**
     * Determines whether a platform is active and selectable.
     */
    public function isSelectable(string $platformCode): bool;
}
