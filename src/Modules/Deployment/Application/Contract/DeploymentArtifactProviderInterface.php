<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Contract;

interface DeploymentArtifactProviderInterface
{
    /**
     * Resolves the firmware binary produced by a successful build.
     *
     * The returned path must refer to a validated, readable firmware
     * binary belonging to the requested build job.
     *
     * @throws \DomainException When the build is not successful or
     *                          has no deployable firmware binary.
     */
    public function getFirmwareBinaryPath(string $buildJobId): string;
}
