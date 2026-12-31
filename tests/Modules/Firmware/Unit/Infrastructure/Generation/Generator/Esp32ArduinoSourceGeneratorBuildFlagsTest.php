<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32ArduinoSourceGenerator;
use DomainException;
use PHPUnit\Framework\TestCase;

final class Esp32ArduinoSourceGeneratorBuildFlagsTest extends TestCase
{
    private const PARTITION_CSV = <<<'CSV'
    # Name, Type, SubType, Offset, Size, Flags
    nvs,data,nvs,0x9000,0x5000,
    app0,app,factory,0x10000,0x300000,
    CSV;

    private function createConfiguration(
        array $flags = [],
        string $boardMcu = 'esp32s3',
    ): FirmwareGenerationConfiguration {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
            'platformio',
            'arduino',
            [
                'platform_version' => '7.1.2',
                'board' => 'esp32s3-devkitc-1',
                'board_mcu' => $boardMcu,
                'flash_capacity_mb' => 16,
                'maximum_application_partition_bytes' => 3145728,
            ],
            FirmwarePartitionTableConfiguration::customCsv(self::PARTITION_CSV),
            $flags,
        );
    }

    private function generatePlatformIo(FirmwareGenerationConfiguration $configuration): string
    {
        $files = iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $configuration,
                new FirmwareGenerationSnapshot([
                    'project_id' => 'project-test',
                    'device_id' => 'device-test',
                    'features' => [],
                ]),
            ),
        );

        foreach ($files as $file) {
            if ($file->getPath() === 'platformio.ini') {
                return $file->getContent();
            }
        }

        self::fail('The generator did not produce platformio.ini.');
    }

    public function testItGeneratesOnlyTheSelectedCatalogueFlags(): void
    {
        $platformIo = $this->generatePlatformIo(
            $this->createConfiguration([
                'core_debug_verbose',
                'usb_cdc_enabled',
            ]),
        );

        self::assertStringContainsString('    -DCORE_DEBUG_LEVEL=5', $platformIo);
        self::assertStringContainsString('    -DARDUINO_USB_CDC_ON_BOOT=1', $platformIo);

        self::assertStringNotContainsString('    -DCORE_DEBUG_LEVEL=0', $platformIo);
        self::assertStringNotContainsString('    -DARDUINO_USB_MODE=0', $platformIo);
    }

    public function testItPreservesSystemManagedFlagsSeparatelyFromUserSelections(): void
    {
        $platformIo = $this->generatePlatformIo(
            $this->createConfiguration(['core_debug_info']),
        );

        self::assertStringContainsString('    -DBOARD_HAS_PSRAM', $platformIo);
        self::assertStringContainsString('    -mfix-esp32-psram-cache-issue', $platformIo);
        self::assertStringContainsString('    -DCONFIG_ESPTOOLPY_FLASHSIZE_16MB', $platformIo);
        self::assertStringContainsString('    -DCONFIG_LWIP_IPV4_NAPT=1', $platformIo);
        self::assertStringContainsString('    -DCONFIG_LWIP_IP_FORWARD=1', $platformIo);
        self::assertStringContainsString('    -DCORE_DEBUG_LEVEL=3', $platformIo);
    }

    public function testItRejectsAFlagThatDoesNotMatchTheImmutableBoardMetadata(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('not compatible with the selected board');

        $this->generatePlatformIo(
            $this->createConfiguration(
                ['usb_mode_hardware_cdc'],
                'esp32c3',
            ),
        );
    }

    public function testItRejectsAnAutomaticallyManagedFlagInTheUserSelection(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('not available for manual selection');

        $this->generatePlatformIo(
            $this->createConfiguration(['managed_board_has_psram']),
        );
    }

    public function testItGeneratesManagedDefinesWithTheirExactValuePresence(): void
    {
        $platformIo = $this->generatePlatformIo(
            $this->createConfiguration(),
        );

        self::assertStringContainsString(
            "    -DCONFIG_ESPTOOLPY_FLASHSIZE_16MB\n",
            $platformIo,
        );

        self::assertStringNotContainsString(
            '-DCONFIG_ESPTOOLPY_FLASHSIZE_16MB=1',
            $platformIo,
        );

        self::assertStringContainsString(
            "    -DCONFIG_LWIP_IP_FORWARD=1\n",
            $platformIo,
        );

        self::assertStringContainsString(
            "    -DCONFIG_LWIP_IPV4_NAPT=1\n",
            $platformIo,
        );
    }
}
