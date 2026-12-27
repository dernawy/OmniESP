<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Contract;

use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;

interface DeploymentExecutorInterface
{
    public function supports(DeploymentStrategy $strategy): bool;

    public function execute(DeploymentExecutionRequest $request,): DeploymentExecutionResult;
}
