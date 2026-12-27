<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Infrastructure\Executor;

use App\Modules\Deployment\Application\Contract\DeploymentExecutorInterface;
use App\Modules\Deployment\Application\Contract\OtaDeploymentTransportInterface;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;

final readonly class OtaDeploymentExecutor implements DeploymentExecutorInterface
{
    public function __construct(private OtaDeploymentTransportInterface $transport,) {
    }

    public function supports(DeploymentStrategy $strategy): bool
    {
        return $strategy === DeploymentStrategy::OTA;
    }

    public function execute(DeploymentExecutionRequest $request,): DeploymentExecutionResult {
        if (!$this->supports($request->strategy)) {
            return DeploymentExecutionResult::failure('The OTA executor cannot handle the requested deployment strategy.');
        }

        return $this->transport->deploy($request);
    }
}
