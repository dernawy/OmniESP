<?php

declare(strict_types=1);

namespace App\Tests\Modules\Hardware\Unit\Application\Service;

use App\Modules\Hardware\Application\Service\HardwarePinCapabilityValidator;
use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Enum\HardwarePinCapability;
use App\Modules\Hardware\Domain\Enum\HardwarePinType;
use App\Modules\Hardware\Domain\Enum\HardwarePlatformType;
use App\Modules\Hardware\Domain\Enum\HardwareSupportLevel;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwarePinRepositoryInterface;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class HardwarePinCapabilityValidatorTest extends TestCase
{
    public function testAcceptsPinWithUartTransmitCapability(): void
    {
        [$validator] = $this->createValidator(
            capabilities: [HardwarePinCapability::UART_TX],
        );

        $validator->assertUartTransmitPin('model-id', 'GPIO17');

        self::assertTrue(true);
    }

    public function testAcceptsPinWithUartReceiveCapability(): void
    {
        [$validator] = $this->createValidator(
            capabilities: [HardwarePinCapability::UART_RX],
        );

        $validator->assertUartReceivePin('model-id', 'GPIO16');

        self::assertTrue(true);
    }

    public function testRejectsEmptyHardwareModelIdentifier(): void
    {
        [$validator] = $this->createValidator();

        $this->expectException(InvalidArgumentException::class);

        $validator->assertUartTransmitPin(' ', 'GPIO17');
    }

    public function testRejectsEmptyPinIdentifier(): void
    {
        [$validator] = $this->createValidator();

        $this->expectException(InvalidArgumentException::class);

        $validator->assertUartTransmitPin('model-id', ' ');
    }

    public function testRejectsUnknownHardwareModel(): void
    {
        $modelRepository = $this->createMock(
            HardwareModelRepositoryInterface::class,
        );
        $pinRepository = $this->createMock(
            HardwarePinRepositoryInterface::class,
        );

        $modelRepository
            ->expects(self::once())
            ->method('findById')
            ->with('unknown-model')
            ->willReturn(null);

        $validator = new HardwarePinCapabilityValidator(
            $modelRepository,
            $pinRepository,
        );

        $this->expectException(InvalidArgumentException::class);

        $validator->assertUartTransmitPin('unknown-model', 'GPIO17');
    }

    public function testRejectsInactiveHardwareModel(): void
    {
        $model = $this->createHardwareModel();
        $model->deactivate();

        $modelRepository = $this->createMock(
            HardwareModelRepositoryInterface::class,
        );
        $pinRepository = $this->createMock(
            HardwarePinRepositoryInterface::class,
        );

        $modelRepository
            ->expects(self::once())
            ->method('findById')
            ->with('model-id')
            ->willReturn($model);

        $pinRepository
            ->expects(self::never())
            ->method('findByIdentifierAndModel');

        $validator = new HardwarePinCapabilityValidator(
            $modelRepository,
            $pinRepository,
        );

        $this->expectException(InvalidArgumentException::class);

        $validator->assertUartTransmitPin('model-id', 'GPIO17');
    }

    public function testRejectsUnknownPin(): void
    {
        $model = $this->createHardwareModel();

        $modelRepository = $this->createMock(
            HardwareModelRepositoryInterface::class,
        );
        $pinRepository = $this->createMock(
            HardwarePinRepositoryInterface::class,
        );

        $modelRepository
            ->method('findById')
            ->willReturn($model);

        $pinRepository
            ->expects(self::once())
            ->method('findByIdentifierAndModel')
            ->with('GPIO17', $model)
            ->willReturn(null);

        $validator = new HardwarePinCapabilityValidator(
            $modelRepository,
            $pinRepository,
        );

        $this->expectException(InvalidArgumentException::class);

        $validator->assertUartTransmitPin('model-id', 'GPIO17');
    }

    public function testRejectsPinWithoutRequiredUartCapability(): void
    {
        [$validator] = $this->createValidator(
            capabilities: [HardwarePinCapability::DIGITAL_OUTPUT],
        );

        $this->expectException(InvalidArgumentException::class);

        $validator->assertUartTransmitPin('model-id', 'GPIO17');
    }

    public function testTrimsIdentifiersBeforeRepositoryLookup(): void
    {
        $model = $this->createHardwareModel();

        $modelRepository = $this->createMock(
            HardwareModelRepositoryInterface::class,
        );
        $pinRepository = $this->createMock(
            HardwarePinRepositoryInterface::class,
        );

        $modelRepository
            ->expects(self::once())
            ->method('findById')
            ->with('model-id')
            ->willReturn($model);

        $pinRepository
            ->expects(self::once())
            ->method('findByIdentifierAndModel')
            ->with('GPIO17', $model)
            ->willReturn(new HardwarePin(
                $model,
                'GPIO17',
                HardwarePinType::GPIO,
                capabilities: [HardwarePinCapability::UART_TX],
            ));

        $validator = new HardwarePinCapabilityValidator(
            $modelRepository,
            $pinRepository,
        );

        $validator->assertUartTransmitPin(' model-id ', ' GPIO17 ');

        self::assertTrue(true);
    }

    /**
     * @return array{HardwarePinCapabilityValidator, HardwareModel, HardwarePin}
     */
    private function createValidator(
        array $capabilities = [HardwarePinCapability::UART_TX],
    ): array {
        $model = $this->createHardwareModel();

        $pin = new HardwarePin(
            $model,
            'GPIO17',
            HardwarePinType::GPIO,
            capabilities: $capabilities,
        );

        $modelRepository = $this->createMock(
            HardwareModelRepositoryInterface::class,
        );
        $pinRepository = $this->createMock(
            HardwarePinRepositoryInterface::class,
        );

        $modelRepository
            ->method('findById')
            ->willReturn($model);

        $pinRepository
            ->method('findByIdentifierAndModel')
            ->willReturn($pin);

        return [
            new HardwarePinCapabilityValidator(
                $modelRepository,
                $pinRepository,
            ),
            $model,
            $pin,
        ];
    }

    private function createHardwareModel(): HardwareModel
    {
        return new HardwareModel(
            new HardwareManufacturer('espressif', 'Espressif'),
            new HardwareFamily(
                'esp32',
                'ESP32',
                HardwarePlatformType::MICROCONTROLLER,
            ),
            'ESP32',
            'ESP32 Board',
            HardwareSupportLevel::SUPPORTED,
        );
    }
}
