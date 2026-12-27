<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Transport;

use App\Modules\Deployment\Application\Contract\UsbSerialDeploymentTransportInterface;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;

final readonly class UnavailableUsbSerialDeploymentTransport implements UsbSerialDeploymentTransportInterface
{
    public function flash(DeploymentExecutionRequest $request,): DeploymentExecutionResult {
        return DeploymentExecutionResult::failure('USB serial deployment transport is not configured. No firmware was flashed.');
    }
}
