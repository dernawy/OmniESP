<?php

declare(strict_types=1);

namespace App\Modules\Deployment\Application\Service;

use App\Modules\Deployment\Application\Contract\DeploymentArtifactProviderInterface;
use App\Modules\Deployment\Application\Contract\DeploymentStrategyResolverInterface;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use Throwable;

final readonly class DeploymentJobProcessor
{
    private const EXECUTION_TIMEOUT_SECONDS = 600;

    public function __construct(private DeploymentJobRepositoryInterface $deploymentRepository, private DeploymentArtifactProviderInterface $artifactProvider, private DeploymentStrategyResolverInterface $executorResolver,) {
    }

    public function process(string $deploymentId): void
    {
        $deployment = $this->deploymentRepository->claimQueued($deploymentId);

        if ($deployment === null) {
            return;
        }

        try {
            $binaryPath = $this->artifactProvider->getFirmwareBinaryPath(
                $deployment->getBuildJobId(),
            );

            $executor = $this->executorResolver->resolve(
                $deployment->getStrategy(),
            );

            $request = new DeploymentExecutionRequest(
                deploymentId: $deployment->getId(),
                deviceId: $deployment->getDeviceId(),
                strategy: $deployment->getStrategy(),
                firmwareBinaryPath: $binaryPath,
                timeoutSeconds: self::EXECUTION_TIMEOUT_SECONDS,
                heartbeatCallback: fn (): bool => $this->deploymentRepository
                    ->refreshHeartbeat($deployment->getId()),
            );

            $result = $executor->execute($request);

            if (!$result->isSuccessful()) {
                $this->deploymentRepository->failIfRunning(
                    $deployment->getId(),
                    $result->getMessage()
                    ?? 'The deployment executor reported a failure.',
                );

                return;
            }

            $this->deploymentRepository->succeedIfRunning(
                $deployment->getId(),
            );
        } catch (Throwable $exception) {
            $this->deploymentRepository->failIfRunning(
                $deployment->getId(),
                'Deployment execution failed. Check the application logs for details.',
            );
        }
    }
}
