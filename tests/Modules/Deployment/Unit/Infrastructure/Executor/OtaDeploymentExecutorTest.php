<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Unit\Infrastructure\Executor;

use App\Modules\Deployment\Application\Contract\OtaDeploymentTransportInterface;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Infrastructure\Executor\OtaDeploymentExecutor;
use PHPUnit\Framework\TestCase;

final class OtaDeploymentExecutorTest extends TestCase
{
    private const DEPLOYMENT_ID = '01900000-0000-7000-8000-000000000001';
    private const DEVICE_ID = '01900000-0000-7000-8000-000000000002';

    private function createRequest(
        DeploymentStrategy $strategy = DeploymentStrategy::OTA,
    ): DeploymentExecutionRequest {
        return new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            $strategy,
            '/var/build/artifacts/firmware.bin',
        );
    }

    public function testSupportsOnlyOtaStrategy(): void
    {
        $transport = $this->createMock(OtaDeploymentTransportInterface::class);
        $executor = new OtaDeploymentExecutor($transport);

        self::assertTrue($executor->supports(DeploymentStrategy::OTA));
        self::assertFalse($executor->supports(DeploymentStrategy::USB_SERIAL));
    }

    public function testDelegatesExecutionToOtaTransport(): void
    {
        $request = $this->createRequest();
        $expectedResult = DeploymentExecutionResult::success();

        $transport = $this->createMock(OtaDeploymentTransportInterface::class);
        $transport
            ->expects(self::once())
            ->method('deploy')
            ->with($request)
            ->willReturn($expectedResult);

        $executor = new OtaDeploymentExecutor($transport);

        self::assertSame($expectedResult, $executor->execute($request));
    }

    public function testPropagatesTransportFailureResult(): void
    {
        $request = $this->createRequest();
        $expectedResult = DeploymentExecutionResult::failure(
            'OTA connection failed.',
        );

        $transport = $this->createMock(OtaDeploymentTransportInterface::class);
        $transport
            ->expects(self::once())
            ->method('deploy')
            ->with($request)
            ->willReturn($expectedResult);

        $executor = new OtaDeploymentExecutor($transport);

        $result = $executor->execute($request);

        self::assertSame($expectedResult, $result);
        self::assertFalse($result->isSuccessful());
        self::assertSame('OTA connection failed.', $result->getMessage());
    }

    public function testRejectsUsbSerialRequestWithoutCallingTransport(): void
    {
        $request = $this->createRequest(DeploymentStrategy::USB_SERIAL);

        $transport = $this->createMock(OtaDeploymentTransportInterface::class);
        $transport
            ->expects(self::never())
            ->method('deploy');

        $executor = new OtaDeploymentExecutor($transport);

        $result = $executor->execute($request);

        self::assertFalse($result->isSuccessful());
        self::assertSame(
            'The OTA executor cannot handle the requested deployment strategy.',
            $result->getMessage(),
        );
    }
}
