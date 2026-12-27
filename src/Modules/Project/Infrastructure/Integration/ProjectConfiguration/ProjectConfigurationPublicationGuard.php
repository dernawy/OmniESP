<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Integration\ProjectConfiguration;

use App\Modules\Project\Application\Contract\ProjectConfigurationPublicationGuardInterface;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationLifecycleService;

final readonly class ProjectConfigurationPublicationGuard implements ProjectConfigurationPublicationGuardInterface
{
    public function __construct(private ProjectConfigurationLifecycleService $lifecycleService,) {
    }

    /**
     * Validates all project configurations and marks them READY before publication.
     *
     * @throws \DomainException When the project configuration is invalid.
     */
    public function assertReadyForPublication(string $projectId): void
    {
        $result = $this->lifecycleService->validateAndSynchronize($projectId);

        if (!$result->isValid()) {
            throw new \DomainException(sprintf('Project "%s" has invalid feature configurations and cannot be published.', $projectId));
        }

        $this->lifecycleService->markProjectReady($projectId);
    }
}
