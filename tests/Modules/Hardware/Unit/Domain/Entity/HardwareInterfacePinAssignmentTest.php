<?php


declare(strict_types=1);

namespace App\Tests\Modules\Hardware\Unit\Domain\Entity;

use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwareInterfacePinAssignment;
use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Enum\HardwareInterfaceType;
use App\Modules\Hardware\Domain\Enum\HardwarePinCapability;
use App\Modules\Hardware\Domain\Enum\HardwarePinType;
use App\Modules\Hardware\Domain\Enum\HardwarePlatformType;
use App\Modules\Hardware\Domain\Enum\HardwareSupportLevel;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class HardwareInterfacePinAssignmentTest extends TestCase
{
    public function testCreatesAssignmentAndNormalizesSignalName(): void
    {
        $model = $this->createHardwareModel();
        $interface = new HardwareInterface(
            $model,
            'UART_0',
            HardwareInterfaceType::UART,
            'UART 0',
        );

        $pin = new HardwarePin(
            $model,
            'GPIO17',
            HardwarePinType::GPIO,
            capabilities: [HardwarePinCapability::UART_TX],
        );

        $assignment = new HardwareInterfacePinAssignment(
            $interface,
            $pin,
            ' tx ',
            true,
            true,
        );

        self::assertSame($interface, $assignment->getHardwareInterface());
        self::assertSame($pin, $assignment->getHardwarePin());
        self::assertSame('TX', $assignment->getSignalName());
        self::assertTrue($assignment->isRequired());
        self::assertTrue($assignment->isDefault());
        self::assertNotSame('', $assignment->getId());
    }

    public function testRejectsPinFromAnotherHardwareModel(): void
    {
        $modelA = $this->createHardwareModel('ESP32_A');
        $modelB = $this->createHardwareModel('ESP32_B');

        $interface = new HardwareInterface(
            $modelA,
            'UART_0',
            HardwareInterfaceType::UART,
            'UART 0',
        );

        $pin = new HardwarePin(
            $modelB,
            'GPIO17',
            HardwarePinType::GPIO,
        );

        $this->expectException(InvalidArgumentException::class);

        new HardwareInterfacePinAssignment($interface, $pin, 'TX');
    }

    public function testRejectsPowerPin(): void
    {
        $model = $this->createHardwareModel();

        $interface = new HardwareInterface(
            $model,
            'UART_0',
            HardwareInterfaceType::UART,
            'UART 0',
        );

        $pin = new HardwarePin(
            $model,
            '5V',
            HardwarePinType::POWER,
        );

        $this->expectException(InvalidArgumentException::class);

        new HardwareInterfacePinAssignment($interface, $pin, 'TX');
    }

    public function testRejectsGroundPin(): void
    {
        $model = $this->createHardwareModel();

        $interface = new HardwareInterface(
            $model,
            'UART_0',
            HardwareInterfaceType::UART,
            'UART 0',
        );

        $pin = new HardwarePin(
            $model,
            'GND',
            HardwarePinType::GROUND,
        );

        $this->expectException(InvalidArgumentException::class);

        new HardwareInterfacePinAssignment($interface, $pin, 'TX');
    }

    public function testRejectsInvalidSignalName(): void
    {
        $model = $this->createHardwareModel();

        $interface = new HardwareInterface(
            $model,
            'UART_0',
            HardwareInterfaceType::UART,
            'UART 0',
        );

        $pin = new HardwarePin(
            $model,
            'GPIO17',
            HardwarePinType::GPIO,
        );

        $this->expectException(InvalidArgumentException::class);

        new HardwareInterfacePinAssignment($interface, $pin, 'TX-RX');
    }

    public function testRejectsEmptySignalName(): void
    {
        $model = $this->createHardwareModel();

        $interface = new HardwareInterface(
            $model,
            'UART_0',
            HardwareInterfaceType::UART,
            'UART 0',
        );

        $pin = new HardwarePin(
            $model,
            'GPIO17',
            HardwarePinType::GPIO,
        );

        $this->expectException(InvalidArgumentException::class);

        new HardwareInterfacePinAssignment($interface, $pin, '   ');
    }

    private function createHardwareModel(string $modelCode = 'ESP32'): HardwareModel
    {
        $manufacturer = new HardwareManufacturer('espressif', 'Espressif');
        $family = new HardwareFamily(
            'esp32',
            'ESP32',
            HardwarePlatformType::MICROCONTROLLER,
        );

        return new HardwareModel(
            $manufacturer,
            $family,
            $modelCode,
            'ESP32 Board',
            HardwareSupportLevel::SUPPORTED,
        );
    }
}
