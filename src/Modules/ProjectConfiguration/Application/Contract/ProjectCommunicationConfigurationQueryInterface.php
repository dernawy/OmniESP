<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Contract;

use App\Modules\ProjectConfiguration\Application\DTO\ProjectCommunicationConfiguration;

interface ProjectCommunicationConfigurationQueryInterface
{
    /**
     * Returns active communication configurations for a project.
     *
     * @return list<ProjectCommunicationConfiguration>
     */
    public function findActiveByProject(string $projectId): array;
}
