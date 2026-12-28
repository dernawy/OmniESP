<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Contract;

use App\Modules\Build\Domain\Entity\BuildJob;

interface BuildSourceProviderInterface
{
    /**
     * Materializes the exact generated firmware source captured by a build job.
     *
     * @return string Absolute path to the temporary source directory.
     *
     * @throws \DomainException When the job binding or its generation attempt is invalid.
     * @throws \RuntimeException When source materialization fails.
     */
    public function getSourceDirectory(BuildJob $buildJob): string;

    /**
     * Removes a temporary source directory previously created by this provider.
     *
     * Implementations must refuse to remove directories outside their
     * configured source root.
     */
    public function cleanup(string $sourceDirectory): void;
}
