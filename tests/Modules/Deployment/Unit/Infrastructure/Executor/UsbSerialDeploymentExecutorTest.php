<?php

declare(strict_types=1);

namespace App\Tests\Modules\Deployment\Unit\Infrastructure\Executor;

use App\Modules\Deployment\Application\Contract\UsbSerialDeploymentTransportInterface;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionRequest;
use App\Modules\Deployment\Application\DTO\DeploymentExecutionResult;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Infrastructure\Executor\UsbSerialDeploymentExecutor;
use PHPUnit\Framework\TestCase;

final class UsbSerialDeploymentExecutorTest extends TestCase
{
    private const DEPLOYMENT_ID = '01900000-0000-7000-8000-000000000001';
    private const DEVICE_ID = '01900000-0000-7000-8000-000000000002';

    private function createRequest(
        DeploymentStrategy $strategy = DeploymentStrategy::USB_SERIAL,
    ): DeploymentExecutionRequest {
        return new DeploymentExecutionRequest(
            self::DEPLOYMENT_ID,
            self::DEVICE_ID,
            $strategy,
            '/var/build/artifacts/firmware.bin',
        );
    }

    public function testSupportsOnlyUsbSerialStrategy(): void
    {
        $transport = $this->createMock(UsbSerialDeploymentTransportInterface::class);
        $executor = new UsbSerialDeploymentExecutor($transport);

        self::assertTrue($executor->supports(DeploymentStrategy::USB_SERIAL));
        self::assertFalse($executor->supports(DeploymentStrategy::OTA));
    }

    public function testDelegatesExecutionToUsbSerialTransport(): void
    {
        $request = $this->createRequest();
        $expectedResult = DeploymentExecutionResult::success();

        $transport = $this->createMock(UsbSerialDeploymentTransportInterface::class);
        $transport
            ->expects(self::once())
            ->method('flash')
            ->with($request)
            ->willReturn($expectedResult);

        $executor = new UsbSerialDeploymentExecutor($transport);

        self::assertSame($expectedResult, $executor->execute($request));
    }

    public function testPropagatesTransportFailureResult(): void
    {
        $request = $this->createRequest();
        $expectedResult = DeploymentExecutionResult::failure(
            'USB serial connection failed.',
        );

        $transport = $this->createMock(UsbSerialDeploymentTransportInterface::class);
        $transport
            ->expects(self::once())
            ->method('flash')
            ->with($request)
            ->willReturn($expectedResult);

        $executor = new UsbSerialDeploymentExecutor($transport);

        $result = $executor->execute($request);

        self::assertSame($expectedResult, $result);
        self::assertFalse($result->isSuccessful());
        self::assertSame(
            'USB serial connection failed.',
            $result->getMessage(),
        );
    }

    public function testRejectsOtaRequestWithoutCallingTransport(): void
    {
        $request = $this->createRequest(DeploymentStrategy::OTA);

        $transport = $this->createMock(UsbSerialDeploymentTransportInterface::class);
        $transport
            ->expects(self::never())
            ->method('flash');

        $executor = new UsbSerialDeploymentExecutor($transport);

        $result = $executor->execute($request);

        self::assertFalse($result->isSuccessful());
        self::assertSame(
            'The USB serial executor cannot handle the requested deployment strategy.',
            $result->getMessage(),
        );
    }
}
