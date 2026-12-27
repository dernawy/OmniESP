<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Contract;

use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;

interface UsbSerialDeploymentTransportInterface
{
    public function flash(DeploymentExecutionRequest $request,): DeploymentExecutionResult;
}
