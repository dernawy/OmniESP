<?php

namespace App\Tests\Modules\Deployment\Unit\Application\Service;

use App\Modules\Deployment\Application\Contract\DeploymentJobDispatcherInterface;
use App\Modules\Deployment\Application\Contract\DeploymentReferenceValidatorInterface;
use App\Modules\Deployment\Application\Service\DeploymentSubmissionService;
use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStatus;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class DeploymentSubmissionServiceTest extends TestCase
{
    public function testItValidatesSavesAndDispatchesADeployment(): void
    {
        $projectId = '01900000-0000-7000-8000-000000000001';
        $deviceId = '01900000-0000-7000-8000-000000000002';
        $firmwareId = '01900000-0000-7000-8000-000000000003';
        $buildJobId = '01900000-0000-7000-8000-000000000004';

        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $validator = $this->createMock(DeploymentReferenceValidatorInterface::class);
        $dispatcher = $this->createMock(DeploymentJobDispatcherInterface::class);

        $validator
            ->expects(self::once())
            ->method('validate')
            ->with(
                $projectId,
                $deviceId,
                $firmwareId,
                $buildJobId,
                DeploymentStrategy::OTA,
            );

        $repository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (DeploymentJob $job): bool =>
                    $job->getStatus() === DeploymentStatus::QUEUED
            ));

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->with(self::isType('string'));

        $service = new DeploymentSubmissionService(
            $repository,
            $validator,
            $dispatcher,
        );

        $job = $service->submit(
            $projectId,
            $deviceId,
            $firmwareId,
            $buildJobId,
            DeploymentStrategy::OTA,
        );

        self::assertInstanceOf(DeploymentJob::class, $job);
        self::assertSame(DeploymentStatus::QUEUED, $job->getStatus());
    }

    public function testItDoesNotSaveOrDispatchWhenValidationFails(): void
    {
        $repository = $this->createMock(DeploymentJobRepositoryInterface::class);
        $validator = $this->createMock(DeploymentReferenceValidatorInterface::class);
        $dispatcher = $this->createMock(DeploymentJobDispatcherInterface::class);

        $validator
            ->expects(self::once())
            ->method('validate')
            ->willThrowException(new \DomainException('Invalid deployment references.'));

        $repository
            ->expects(self::never())
            ->method('save');

        $dispatcher
            ->expects(self::never())
            ->method('dispatch');

        $service = new DeploymentSubmissionService(
            $repository,
            $validator,
            $dispatcher,
        );

        $this->expectException(\DomainException::class);

        $service->submit(
            '01900000-0000-7000-8000-000000000001',
            '01900000-0000-7000-8000-000000000002',
            '01900000-0000-7000-8000-000000000003',
            '01900000-0000-7000-8000-000000000004',
            DeploymentStrategy::OTA,
        );
    }
}
