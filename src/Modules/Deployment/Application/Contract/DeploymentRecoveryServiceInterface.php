<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Contract;

interface DeploymentRecoveryServiceInterface
{
    /**
     * @return list<string>
     */
    public function recoverStaleDeployments(int $limit = 50): array;
}
