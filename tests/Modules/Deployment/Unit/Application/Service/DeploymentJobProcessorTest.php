<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Unit\Application\Service;

use App\Modules\Deployment\Application\Contract\DeploymentArtifactProviderInterface;
use App\Modules\Deployment\Application\Contract\DeploymentExecutorInterface;
use App\Modules\Deployment\Application\Contract\DeploymentStrategyResolverInterface;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;
use App\Modules\Deployment\Application\Service\DeploymentJobProcessor;
use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DeploymentJobProcessorTest extends TestCase
{
    private const PROJECT_ID = '01900000-0000-7000-8000-000000000001';
    private const DEVICE_ID = '01900000-0000-7000-8000-000000000002';
    private const FIRMWARE_ID = '01900000-0000-7000-8000-000000000003';
    private const BUILD_ID = '01900000-0000-7000-8000-000000000004';

    private function createRunningJob(): DeploymentJob
    {
        $job = DeploymentJob::create(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_ID,
            DeploymentStrategy::OTA,
        );

        $job->start();

        return $job;
    }

    public function testItProcessesADeploymentSuccessfully(): void
    {
        $job = $this->createRunningJob();

        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);
        $executor = $this->createMock(DeploymentExecutorInterface::class);

        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->with($job->getId())
            ->willReturn($job);

        $artifactProvider
            ->expects(self::once())
            ->method('getFirmwareBinaryPath')
            ->with(self::BUILD_ID)
            ->willReturn('/tmp/firmware.bin');

        $resolver
            ->expects(self::once())
            ->method('resolve')
            ->with(DeploymentStrategy::OTA)
            ->willReturn($executor);

        $executor
            ->expects(self::once())
            ->method('execute')
            ->with(self::callback(
                static fn (DeploymentExecutionRequest $request): bool =>
                    $request->deploymentId === $job->getId()
                    && $request->deviceId === self::DEVICE_ID
                    && $request->firmwareBinaryPath === '/tmp/firmware.bin',
            ))
            ->willReturn(DeploymentExecutionResult::success());

        $repository
            ->expects(self::once())
            ->method('succeedIfRunning')
            ->with($job->getId())
            ->willReturn(true);

        $repository
            ->expects(self::never())
            ->method('save');

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $processor->process($job->getId());
    }

    public function testItDoesNothingWhenTheJobCannotBeClaimed(): void
    {
        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);

        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->with(self::BUILD_ID)
            ->willReturn(null);

        $artifactProvider
            ->expects(self::never())
            ->method('getFirmwareBinaryPath');

        $resolver
            ->expects(self::never())
            ->method('resolve');

        $repository
            ->expects(self::never())
            ->method('save');

        $repository
            ->expects(self::never())
            ->method('succeedIfRunning');

        $repository
            ->expects(self::never())
            ->method('failIfRunning');

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $processor->process(self::BUILD_ID);
    }

    public function testItMarksTheDeploymentFailedWhenExecutorReturnsFailure(): void
    {
        $job = $this->createRunningJob();

        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);
        $executor = $this->createMock(DeploymentExecutorInterface::class);

        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->with($job->getId())
            ->willReturn($job);

        $artifactProvider
            ->expects(self::once())
            ->method('getFirmwareBinaryPath')
            ->with(self::BUILD_ID)
            ->willReturn('/tmp/firmware.bin');

        $resolver
            ->expects(self::once())
            ->method('resolve')
            ->with(DeploymentStrategy::OTA)
            ->willReturn($executor);

        $executor
            ->expects(self::once())
            ->method('execute')
            ->willReturn(DeploymentExecutionResult::failure('Upload failed.'));

        $repository
            ->expects(self::once())
            ->method('failIfRunning')
            ->with($job->getId(), 'Upload failed.')
            ->willReturn(true);

        $repository
            ->expects(self::never())
            ->method('succeedIfRunning');

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $processor->process($job->getId());
    }

    public function testItMarksTheDeploymentFailedWhenArtifactProviderThrows(): void
    {
        $job = $this->createRunningJob();

        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $artifactProvider = $this->createMock(DeploymentArtifactProviderInterface::class);
        $resolver = $this->createMock(DeploymentStrategyResolverInterface::class);

        $repository
            ->expects(self::once())
            ->method('claimQueued')
            ->with($job->getId())
            ->willReturn($job);

        $artifactProvider
            ->expects(self::once())
            ->method('getFirmwareBinaryPath')
            ->with(self::BUILD_ID)
            ->willThrowException(
                new RuntimeException('Artifact unavailable.'),
            );

        $repository
            ->expects(self::once())
            ->method('failIfRunning')
            ->with(
                $job->getId(),
                'Deployment execution failed. Check the application logs for details.',
            )
            ->willReturn(true);

        $repository
            ->expects(self::never())
            ->method('succeedIfRunning');

        $resolver
            ->expects(self::never())
            ->method('resolve');

        $processor = new DeploymentJobProcessor(
            $repository,
            $artifactProvider,
            $resolver,
        );

        $processor->process($job->getId());
    }
}
