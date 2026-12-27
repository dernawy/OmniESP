<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Transport;

use App\Modules\Deployment\Application\Contract\OtaDeploymentTransportInterface;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;

final readonly class UnavailableOtaDeploymentTransport implements OtaDeploymentTransportInterface
{
    public function deploy(DeploymentExecutionRequest $request,): DeploymentExecutionResult {
        return DeploymentExecutionResult::failure('OTA deployment transport is not configured. No firmware was uploaded.');
    }
}
