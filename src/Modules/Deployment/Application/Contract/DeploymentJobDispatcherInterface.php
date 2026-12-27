<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Contract;

interface DeploymentJobDispatcherInterface
{
    public function dispatch(string $deploymentId): void;
}
