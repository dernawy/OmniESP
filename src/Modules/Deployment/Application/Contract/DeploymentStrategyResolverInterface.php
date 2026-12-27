<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Contract;

use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;

interface DeploymentStrategyResolverInterface
{
    public function resolve(DeploymentStrategy $strategy,): DeploymentExecutorInterface;
}
