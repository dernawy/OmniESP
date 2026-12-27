<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Executor;

use App\Modules\Deployment\Application\Contract\DeploymentExecutorInterface;
use App\Modules\Deployment\Application\Contract\UsbSerialDeploymentTransportInterface;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;

final readonly class UsbSerialDeploymentExecutor implements DeploymentExecutorInterface
{
    public function __construct(private UsbSerialDeploymentTransportInterface $transport,) {
    }

    public function supports(DeploymentStrategy $strategy): bool
    {
        return $strategy === DeploymentStrategy::USB_SERIAL;
    }

    public function execute(DeploymentExecutionRequest $request,): DeploymentExecutionResult {

        if (!$this->supports($request->strategy)) {
            return DeploymentExecutionResult::failure('The USB serial executor cannot handle the requested deployment strategy.');
        }

        return $this->transport->flash($request);
    }
}
