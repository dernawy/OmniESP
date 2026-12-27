<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Contract;

interface BuildSourceProviderInterface
{
    /**
     * Materializes the generated firmware source into an isolated directory.
     *
     * @return string Absolute path to the temporary source directory.
     *
     * @throws \DomainException When the firmware or its source is unavailable.
     * @throws \RuntimeException When source materialization fails.
     */
    public function getSourceDirectory(string $firmwareId): string;

    /**
     * Removes a temporary source directory previously created by this provider.
     *
     * Implementations must refuse to remove directories outside their
     * configured source root.
     */
    public function cleanup(string $sourceDirectory): void;
}
