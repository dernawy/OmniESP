<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Unit\Application\Service;

use App\Modules\Deployment\Application\Contract\DeploymentArtifactProviderInterface;
use App\Modules\Deployment\Application\Contract\DeploymentStrategyResolverInterface;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;
use App\Modules\Deployment\Application\Service\DeploymentJobProcessor;
use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use App\Modules\Deployment\Application\Contract\DeploymentExecutorInterface;
use PHPUnit\Framework\TestCase;

final class DeploymentJobProcessorHeartbeatTest extends TestCase
{
    private const PROJECT_ID = '01900000-0000-7000-8000-000000000001';
    private const DEVICE_ID = '01900000-0000-7000-8000-000000000002';
    private const FIRMWARE_ID = '01900000-0000-7000-8000-000000000003';
    private const BUILD_JOB_ID = '01900000-0000-7000-8000-000000000004';

    public function testItPassesAWorkingHeartbeatCallbackToTheExecutor(): void
    {
        $deployment = DeploymentJob::create(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_JOB_ID,
            DeploymentStrategy::OTA,
        );

        $deployment->start();

        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);
        $executor = $this->createMock(DeploymentExecutorInterface::class);

        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->with($deployment->getId())
            ->willReturn($deployment);

        $artifactProvider
            ->expects(self::once())
            ->method('getFirmwareBinaryPath')
            ->with(self::BUILD_JOB_ID)
            ->willReturn('/tmp/firmware.bin');

        $resolver
            ->expects(self::once())
            ->method('resolve')
            ->with(DeploymentStrategy::OTA)
            ->willReturn($executor);

        $repository
            ->expects(self::once())
            ->method('refreshHeartbeat')
            ->with($deployment->getId())
            ->willReturn(true);

        $executor
            ->expects(self::once())
            ->method('execute')
            ->with(self::callback(
                static function (DeploymentExecutionRequest $request): bool {
                    return $request->refreshHeartbeat();
                },
            ))
            ->willReturn(DeploymentExecutionResult::success());

        $repository
            ->expects(self::once())
            ->method('succeedIfRunning')
            ->with($deployment->getId())
            ->willReturn(true);

        $repository
            ->expects(self::never())
            ->method('save');

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $processor->process($deployment->getId());
    }
}
