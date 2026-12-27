<?php

namespace App\Tests\Modules\Deployment\Unit\Application\DTO;

use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use PHPUnit\Framework\TestCase;

final class DeploymentExecutionRequestTest extends TestCase
{
    private const DEPLOYMENT_ID = '01900000-0000-7000-8000-000000000001';
    private const DEVICE_ID = '01900000-0000-7000-8000-000000000002';

    public function testItCreatesAValidRequest(): void
    {
        $request = new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            '/tmp/firmware.bin',
        );

        self::assertSame(self::DEPLOYMENT_ID, $request->deploymentId);
        self::assertSame(self::DEVICE_ID, $request->deviceId);
        self::assertSame(DeploymentStrategy::OTA, $request->strategy);
        self::assertSame('/tmp/firmware.bin', $request->firmwareBinaryPath);
        self::assertSame(600, $request->timeoutSeconds);
    }

    public function testItAcceptsACustomTimeout(): void
    {
        $request = new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::USB_SERIAL,
            '/tmp/firmware.bin',
            120,
        );

        self::assertSame(120, $request->timeoutSeconds);
    }

    public function testItRejectsInvalidDeploymentId(): void
    {
        $this->expectException(\DomainException::class);

        new DeploymentExecutionRequest(
            'invalid',
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            '/tmp/firmware.bin',
        );
    }

    public function testItRejectsInvalidDeviceId(): void
    {
        $this->expectException(\DomainException::class);

        new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            'invalid',
            DeploymentStrategy::OTA,
            '/tmp/firmware.bin',
        );
    }

    public function testItRejectsAnEmptyBinaryPath(): void
    {
        $this->expectException(\DomainException::class);

        new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            ' ',
        );
    }

    public function testItRejectsANulByteInTheBinaryPath(): void
    {
        $this->expectException(\DomainException::class);

        new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            "/tmp/firmware\0.bin",
        );
    }

    public function testItRejectsTimeoutBelowMinimum(): void
    {
        $this->expectException(\DomainException::class);

        new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            '/tmp/firmware.bin',
            0,
        );
    }

    public function testItRejectsTimeoutAboveMaximum(): void
    {
        $this->expectException(\DomainException::class);

        new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            '/tmp/firmware.bin',
            3601,
        );
    }

    public function testReturnsFalseWhenNoHeartbeatCallbackIsConfigured(): void
    {
        $request = new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            '/tmp/firmware.bin',
        );

        self::assertFalse($request->refreshHeartbeat());
    }

    public function testReturnsTrueWhenHeartbeatCallbackSucceeds(): void
    {
        $request = new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            '/tmp/firmware.bin',
            600,
            static fn (): bool => true,
        );

        self::assertTrue($request->refreshHeartbeat());
    }

    public function testReturnsFalseWhenHeartbeatCallbackFails(): void
    {
        $request = new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            '/tmp/firmware.bin',
            600,
            static fn (): bool => false,
        );

        self::assertFalse($request->refreshHeartbeat());
    }

    public function testInvokesHeartbeatCallbackEveryTimeItIsRequested(): void
    {
        $invocations = 0;

        $request = new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            '/tmp/firmware.bin',
            600,
            static function () use (&$invocations): bool {
                ++$invocations;

                return true;
            },
        );

        self::assertTrue($request->refreshHeartbeat());
        self::assertTrue($request->refreshHeartbeat());
        self::assertTrue($request->refreshHeartbeat());

        self::assertSame(3, $invocations);
    }

    public function testPropagatesHeartbeatCallbackExceptions(): void
    {
        $request = new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            DeploymentStrategy::OTA,
            '/tmp/firmware.bin',
            600,
            static function (): bool {
                throw new \RuntimeException('Heartbeat database failure.');
            },
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Heartbeat database failure.');

        $request->refreshHeartbeat();
    }
}
