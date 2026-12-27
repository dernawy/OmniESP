<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Unit\Domain\Entity;

use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStatus;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use PHPUnit\Framework\TestCase;

final class DeploymentJobTest extends TestCase
{
    private const PROJECT_ID = '01912345-6789-7abc-8def-012345678901';
    private const DEVICE_ID = '01912345-6789-7abc-8def-012345678902';
    private const FIRMWARE_ID = '01912345-6789-7abc-8def-012345678903';
    private const BUILD_JOB_ID = '01912345-6789-7abc-8def-012345678904';

    public function testItRejectsInvalidFirmwareIdentifier(): void
    {
        $this->expectException(\DomainException::class);

        DeploymentJob::create(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'invalid-firmware-id',
            self::BUILD_JOB_ID,
            DeploymentStrategy::OTA,
        );
    }

    public function testItRejectsInvalidBuildJobIdentifier(): void
    {
        $this->expectException(\DomainException::class);

        DeploymentJob::create(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            'invalid-build-job-id',
            DeploymentStrategy::OTA,
        );
    }

    public function testItCreatesAQueuedDeploymentJob(): void
    {
        $job = $this->createJob();

        self::assertNotEmpty($job->getId());
        self::assertSame(self::PROJECT_ID, $job->getProjectId());
        self::assertSame(self::DEVICE_ID, $job->getDeviceId());
        self::assertSame(self::FIRMWARE_ID, $job->getFirmwareId());
        self::assertSame(self::BUILD_JOB_ID, $job->getBuildJobId());

        self::assertSame(DeploymentStrategy::OTA, $job->getStrategy());
        self::assertSame(DeploymentStatus::QUEUED, $job->getStatus());

        self::assertSame(0, $job->getAttemptCount());
        self::assertNull($job->getFailureMessage());
        self::assertNull($job->getStartedAt());
        self::assertNull($job->getFinishedAt());

        self::assertNotNull($job->getCreatedAt());
        self::assertNotNull($job->getUpdatedAt());
    }

    public function testItStartsAQueuedDeploymentJob(): void
    {
        $job = $this->createJob();

        $job->start();

        self::assertSame(DeploymentStatus::RUNNING, $job->getStatus());
        self::assertSame(1, $job->getAttemptCount());
        self::assertNotNull($job->getStartedAt());
        self::assertNull($job->getFinishedAt());
        self::assertNull($job->getFailureMessage());
    }

    public function testItRejectsStartingAnAlreadyRunningDeployment(): void
    {
        $job = $this->createJob();

        $job->start();

        $this->expectException(\DomainException::class);

        $job->start();
    }

    public function testItCompletesADeploymentSuccessfully(): void
    {
        $job = $this->createJob();

        $job->start();
        $job->succeed();

        self::assertSame(DeploymentStatus::SUCCEEDED, $job->getStatus());
        self::assertSame(1, $job->getAttemptCount());
        self::assertNotNull($job->getStartedAt());
        self::assertNotNull($job->getFinishedAt());
        self::assertNull($job->getFailureMessage());
    }

    public function testItFailsADeploymentAndStoresTheFailureMessage(): void
    {
        $job = $this->createJob();

        $job->start();
        $job->fail('Device did not respond.');

        self::assertSame(DeploymentStatus::FAILED, $job->getStatus());
        self::assertSame(1, $job->getAttemptCount());
        self::assertSame('Device did not respond.', $job->getFailureMessage());
        self::assertNotNull($job->getFinishedAt());
    }

    public function testItRetriesAFailedDeployment(): void
    {
        $job = $this->createJob();

        $job->start();
        $job->fail('Temporary transport failure.');
        $job->retry();

        self::assertSame(DeploymentStatus::QUEUED, $job->getStatus());
        self::assertSame(1, $job->getAttemptCount());
        self::assertNull($job->getFailureMessage());
        self::assertNull($job->getStartedAt());
        self::assertNull($job->getFinishedAt());
    }

    public function testItCanCompleteADeploymentAfterRetry(): void
    {
        $job = $this->createJob();

        $job->start();
        $job->fail('Temporary transport failure.');
        $job->retry();

        $job->start();
        $job->succeed();

        self::assertSame(DeploymentStatus::SUCCEEDED, $job->getStatus());
        self::assertSame(2, $job->getAttemptCount());
        self::assertNotNull($job->getFinishedAt());
    }

    public function testItCancelsAQueuedDeployment(): void
    {
        $job = $this->createJob();

        $job->cancel();

        self::assertSame(DeploymentStatus::CANCELLED, $job->getStatus());
        self::assertNotNull($job->getFinishedAt());
        self::assertSame(0, $job->getAttemptCount());
    }

    public function testItRejectsInvalidProjectIdentifier(): void
    {
        $this->expectException(\DomainException::class);

        DeploymentJob::create(
            'invalid-project-id',
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_JOB_ID,
            DeploymentStrategy::OTA,
        );
    }

    public function testItRejectsInvalidDeviceIdentifier(): void
    {
        $this->expectException(\DomainException::class);

        DeploymentJob::create(
            self::PROJECT_ID,
            'invalid-device-id',
            self::FIRMWARE_ID,
            self::BUILD_JOB_ID,
            DeploymentStrategy::OTA,
        );
    }

    private function createJob(): DeploymentJob
    {
        return DeploymentJob::create(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_JOB_ID,
            DeploymentStrategy::OTA,
        );
    }
}
