<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Unit\Application\Service;

use App\Modules\Deployment\Application\Contract\DeploymentArtifactProviderInterface;
use App\Modules\Deployment\Application\Contract\DeploymentExecutorInterface;
use App\Modules\Deployment\Application\Contract\DeploymentStrategyResolverInterface;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;
use App\Modules\Deployment\Application\Service\DeploymentJobProcessor;
use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DeploymentJobProcessorReliabilityTest extends TestCase
{
    private const PROJECT_ID = '01900000-0000-7000-8000-000000000001';
    private const DEVICE_ID = '01900000-0000-7000-8000-000000000002';
    private const FIRMWARE_ID = '01900000-0000-7000-8000-000000000003';
    private const BUILD_JOB_ID = '01900000-0000-7000-8000-000000000004';

    public function testItUsesGuardedSuccessTransition(): void
    {
        $deployment = $this->createRunningDeployment();

        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);
        $executor = $this->createMock(DeploymentExecutorInterface::class);

        $this->configureClaim($repository, $deployment);

        $this->configureExecution(
            $artifactProvider,
            $resolver,
            $executor,
            DeploymentExecutionResult::success(),
        );

        $repository
            ->expects(self::once())
            ->method('succeedIfRunning')
            ->with($deployment->getId())
            ->willReturn(true);

        $repository
            ->expects(self::never())
            ->method('failIfRunning');

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $processor->process($deployment->getId());
    }

    public function testItUsesGuardedFailureTransitionWhenExecutorFails(): void
    {
        $deployment = $this->createRunningDeployment();

        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);
        $executor = $this->createMock(DeploymentExecutorInterface::class);

        $this->configureClaim($repository, $deployment);

        $this->configureExecution(
            $artifactProvider,
            $resolver,
            $executor,
            DeploymentExecutionResult::failure('Transport failed.'),
        );

        $repository
            ->expects(self::once())
            ->method('failIfRunning')
            ->with($deployment->getId(), 'Transport failed.')
            ->willReturn(true);

        $repository
            ->expects(self::never())
            ->method('succeedIfRunning');

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $processor->process($deployment->getId());
    }

    public function testItUsesGuardedFailureTransitionWhenExecutorThrows(): void
    {
        $deployment = $this->createRunningDeployment();

        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);
        $executor = $this->createMock(DeploymentExecutorInterface::class);

        $this->configureClaim($repository, $deployment);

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

        $executor
            ->expects(self::once())
            ->method('execute')
            ->willThrowException(
                new RuntimeException('Private transport details.'),
            );

        $repository
            ->expects(self::once())
            ->method('failIfRunning')
            ->with(
                $deployment->getId(),
                'Deployment execution failed. Check the application logs for details.',
            )
            ->willReturn(true);

        $repository
            ->expects(self::never())
            ->method('succeedIfRunning');

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $processor->process($deployment->getId());
    }

    public function testItDoesNothingWhenDeploymentCannotBeClaimed(): void
    {
        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);

        $deploymentId = '01900000-0000-7000-8000-000000000099';

        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->with($deploymentId)
            ->willReturn(null);

        $artifactProvider
            ->expects(self::never())
            ->method('getFirmwareBinaryPath');

        $resolver
            ->expects(self::never())
            ->method('resolve');

        $repository
            ->expects(self::never())
            ->method('succeedIfRunning');

        $repository
            ->expects(self::never())
            ->method('failIfRunning');

        $repository
            ->expects(self::never())
            ->method('refreshHeartbeat');

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $processor->process($deploymentId);
    }

    public function testItProvidesAHeartbeatCallbackToTheExecutor(): void
    {
        $deployment = $this->createRunningDeployment();

        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);
        $executor = $this->createMock(DeploymentExecutorInterface::class);

        $this->configureClaim($repository, $deployment);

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
                static function ($request): bool {
                    return $request->refreshHeartbeat();
                },
            ))
            ->willReturn(DeploymentExecutionResult::success());

        $repository
            ->expects(self::once())
            ->method('succeedIfRunning')
            ->with($deployment->getId())
            ->willReturn(true);

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $processor->process($deployment->getId());
    }

    private function createRunningDeployment(): DeploymentJob
    {
        $deployment = DeploymentJob::create(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_JOB_ID,
            DeploymentStrategy::OTA,
        );

        $deployment->start();

        return $deployment;
    }

    private function configureClaim(
        DeploymentJobRepositoryInterface $repository,
        DeploymentJob $deployment,
    ): void {
        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->with($deployment->getId())
            ->willReturn($deployment);
    }

    private function configureExecution(
        DeploymentArtifactProviderInterface $artifactProvider,
        DeploymentStrategyResolverInterface $resolver,
        DeploymentExecutorInterface $executor,
        DeploymentExecutionResult $result,
    ): void {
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

        $executor
            ->expects(self::once())
            ->method('execute')
            ->willReturn($result);
    }
}
