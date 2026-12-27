<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Contract;

use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;

interface DeploymentReferenceValidatorInterface
{
    /**
     * Validates all references and deployment eligibility.
     *
     * Implementations must verify that:
     * - The device belongs to the project.
     * - The firmware belongs to the intended project/device.
     * - The build belongs to the referenced firmware.
     * - The build completed successfully.
     * - The device is eligible for deployment.
     * - The requested strategy is supported for the target.
     *
     * @throws \DomainException When any reference or eligibility
     *                          requirement is invalid.
     */
    public function validate(string $projectId, string $deviceId, string $firmwareId, string $buildJobId, DeploymentStrategy $strategy,): void;
}
