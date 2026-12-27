<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Unit\Domain\Entity;

use App\Modules\Deployment\Domain\Entity\DeploymentJob;
use App\Modules\Deployment\Domain\Enum\DeploymentStatus;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use DomainException;
use PHPUnit\Framework\TestCase;

final class DeploymentJobHeartbeatTest extends TestCase
{
    private const PROJECT_ID = '01900000-0000-7000-8000-000000000001';
    private const DEVICE_ID = '01900000-0000-7000-8000-000000000002';
    private const FIRMWARE_ID = '01900000-0000-7000-8000-000000000003';
    private const BUILD_JOB_ID = '01900000-0000-7000-8000-000000000004';

    private function createDeployment(): DeploymentJob
    {
        return DeploymentJob::create(
            self::PROJECT_ID,
            self::DEVICE_ID,
            self::FIRMWARE_ID,
            self::BUILD_JOB_ID,
            DeploymentStrategy::OTA,
        );
    }

    public function testNewDeploymentHasNoHeartbeat(): void
    {
        $deployment = $this->createDeployment();

        self::assertNull($deployment->getHeartbeatAt());
    }

    public function testStartingDeploymentInitializesHeartbeat(): void
    {
        $deployment = $this->createDeployment();

        $deployment->start();

        self::assertSame(DeploymentStatus::RUNNING, $deployment->getStatus());
        self::assertNotNull($deployment->getHeartbeatAt());
    }

    public function testHeartbeatRefreshesRunningDeployment(): void
    {
        $deployment = $this->createDeployment();
        $deployment->start();

        $deployment->heartbeat();

        self::assertNotNull($deployment->getHeartbeatAt());
        self::assertSame(DeploymentStatus::RUNNING, $deployment->getStatus());
    }

    public function testHeartbeatIsRejectedWhenDeploymentIsNotRunning(): void
    {
        $deployment = $this->createDeployment();

        $this->expectException(DomainException::class);

        $deployment->heartbeat();
    }

    public function testSuccessfulDeploymentClearsHeartbeat(): void
    {
        $deployment = $this->createDeployment();
        $deployment->start();

        $deployment->succeed();

        self::assertSame(DeploymentStatus::SUCCEEDED, $deployment->getStatus());
        self::assertNull($deployment->getHeartbeatAt());
    }

    public function testFailedDeploymentClearsHeartbeat(): void
    {
        $deployment = $this->createDeployment();
        $deployment->start();

        $deployment->fail('Deployment failed.');

        self::assertSame(DeploymentStatus::FAILED, $deployment->getStatus());
        self::assertNull($deployment->getHeartbeatAt());
    }

    public function testRetryClearsHeartbeat(): void
    {
        $deployment = $this->createDeployment();
        $deployment->start();
        $deployment->heartbeat();
        $deployment->fail('Deployment failed.');

        $deployment->retry();

        self::assertSame(DeploymentStatus::QUEUED, $deployment->getStatus());
        self::assertNull($deployment->getHeartbeatAt());
    }

    public function testCancellingDeploymentClearsHeartbeat(): void
    {
        $deployment = $this->createDeployment();
        $deployment->start();

        $deployment->cancel();

        self::assertSame(DeploymentStatus::CANCELLED, $deployment->getStatus());
        self::assertNull($deployment->getHeartbeatAt());
    }
}
