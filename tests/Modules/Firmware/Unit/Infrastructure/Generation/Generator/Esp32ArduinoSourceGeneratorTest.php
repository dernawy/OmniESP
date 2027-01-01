<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32ArduinoSourceGenerator;
use PHPUnit\Framework\TestCase;

final class Esp32ArduinoSourceGeneratorTest extends TestCase
{

    private const PARTITION_CSV = <<<'CSV'
    # Name, Type, SubType, Offset, Size, Flags
    nvs,data,nvs,0x9000,0x5000,
    otadata,data,ota,0xE000,0x2000,
    app0,app,ota_0,0x10000,0x600000,
    app1,app,ota_1,0x610000,0x600000,
    spiffs,data,spiffs,0xC10000,0x280000,
    coredump,data,coredump,0xE90000,0x10000,
    CSV;

    private function createConfiguration(
        FirmwareTargetType $targetType = FirmwareTargetType::MCU,
        string $platform = 'esp32',
        string $target = 'esp32',
        string $toolchain = 'platformio',
        string $framework = 'arduino',
        array $options = [],
    ): FirmwareGenerationConfiguration {
        return new FirmwareGenerationConfiguration(
            $targetType,
            $platform,
            $target,
            $toolchain,
            $framework,
            array_merge(
                [
                    'platform_version' => '7.1.2',
                    'flash_capacity_mb' => 16,
                    'maximum_application_partition_bytes' => 6291456,
                    'flash_mode' => 'dio',
                    'flash_frequency' => '40000000L',
                    'monitor_speed' => 115200,
                ],
                $options,
            ),
            FirmwarePartitionTableConfiguration::customCsv(
                self::PARTITION_CSV,
            ),
        );
    }

    private function createSnapshot(): FirmwareGenerationSnapshot
    {
        return new FirmwareGenerationSnapshot([
            'project_id' => 'project-test',
            'device_id' => 'device-test',
            'features' => [],
        ]);
    }

    /**
     * @throws \JsonException
     */
    public function testItUsesTheSelectedBuildEnvironmentName(): void
    {
        $generator = new Esp32ArduinoSourceGenerator();
        $files = iterator_to_array($generator->generate(
            $this->createConfiguration(options: ['build_environment' => 'media_box']),
            $this->createSnapshot(),
        ));
        $platformIo = array_values(array_filter($files, static fn ($file): bool => $file->getPath() === 'platformio.ini'))[0];

        self::assertStringContainsString('[env:media_box]', $platformIo->getContent());
    }
    public function testItSupportsEsp32ArduinoPlatformIo(): void
    {
        $generator = new Esp32ArduinoSourceGenerator();

        self::assertTrue(
            $generator->supports($this->createConfiguration()),
        );
    }

    public function testItRejectsUnsupportedConfigurations(): void
    {
        $generator = new Esp32ArduinoSourceGenerator();

        self::assertFalse(
            $generator->supports(
                $this->createConfiguration(
                    targetType: FirmwareTargetType::LINUX_SBC,
                ),
            ),
        );

        self::assertFalse(
            $generator->supports(
                $this->createConfiguration(
                    platform: 'stm32',
                ),
            ),
        );

        self::assertFalse(
            $generator->supports(
                $this->createConfiguration(
                    framework: 'esp-idf',
                ),
            ),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItGeneratesTheExpectedProjectFiles(): void
    {
        $generator = new Esp32ArduinoSourceGenerator();

        $files = iterator_to_array(
            $generator->generate(
                $this->createConfiguration(),
                $this->createSnapshot(),
            ),
        );

        self::assertCount(5, $files);

        $filesByPath = [];

        foreach ($files as $file) {
            $filesByPath[$file->getPath()] = $file->getContent();
        }

        self::assertArrayHasKey('platformio.ini', $filesByPath);
        self::assertStringContainsString('[env:esp32]', $filesByPath['platformio.ini']);
        self::assertArrayHasKey('omni-partitions.csv', $filesByPath);
        self::assertSame(self::PARTITION_CSV, $filesByPath['omni-partitions.csv'],);
        self::assertArrayHasKey('src/main.cpp', $filesByPath);
        self::assertArrayHasKey('omni-firmware-manifest.json', $filesByPath);
        self::assertArrayHasKey('include/omni/communication/uart_config.hpp', $filesByPath,);

        self::assertStringContainsString('platform = espressif32', $filesByPath['platformio.ini'],);

        self::assertStringContainsString('board_build.partitions = omni-partitions.csv', $filesByPath['platformio.ini'],);

        self::assertStringContainsString('board_upload.maximum_size = 6291456', $filesByPath['platformio.ini'],);

        self::assertStringContainsString('framework = arduino', $filesByPath['platformio.ini'],);

        self::assertStringContainsString('#include <Arduino.h>', $filesByPath['src/main.cpp'],);

        self::assertStringContainsString('#include <omni/communication/uart_config.hpp>', $filesByPath['src/main.cpp'],);

        self::assertStringContainsString('struct UartConnectionConfig', $filesByPath['include/omni/communication/uart_config.hpp'],);

        $manifest = json_decode($filesByPath['omni-firmware-manifest.json'], true, 512, JSON_THROW_ON_ERROR,);

        self::assertSame('omni-esp-esp32-arduino', $manifest['generator'],);

        self::assertSame('esp32', $manifest['platform_code'],);

        self::assertSame(
            'custom_csv',
            $manifest['partition_table']['mode'],
        );

        self::assertSame(
            'omni-partitions.csv',
            $manifest['partition_table']['filename'],
        );

        self::assertSame(
            hash('sha256', self::PARTITION_CSV),
            $manifest['partition_table']['sha256'],
        );

        self::assertSame(
            6291456,
            $manifest['partition_table']['maximum_application_partition_bytes'],
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItUsesTheConfiguredBoardIdentifier(): void
    {
        $generator = new Esp32ArduinoSourceGenerator();

        $files = iterator_to_array(
            $generator->generate(
                $this->createConfiguration(
                    options: ['board' => 'esp32-s3-devkitc-1'],
                ),
                $this->createSnapshot(),
            ),
        );

        self::assertStringContainsString(
            'board = esp32-s3-devkitc-1',
            $files[0]->getContent(),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnInvalidBoardIdentifier(): void
    {
        $generator = new Esp32ArduinoSourceGenerator();

        $this->expectException(\DomainException::class);

        iterator_to_array(
            $generator->generate(
                $this->createConfiguration(
                    options: ['board' => '../invalid'],
                ),
                $this->createSnapshot(),
            ),
        );
    }

    public function testAudioFirmwareRequiresASelectedCustomAudioLibrary(): void
    {
        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => 'project-test',
            'device_id' => 'device-test',
            'features' => [
                ['feature_code' => 'INTERNET_RADIO'],
            ],
            'communications' => [
                [
                    'connection_id' => '33333333-3333-4333-8333-333333333333',
                    'remote_device_id' => '44444444-4444-4444-8444-444444444444',
                    'role' => 'target',
                    'protocol' => 'UART',
                    'communication_mode' => 'UART_RX_COMMANDS',
                    'tx_pin' => 'GPIO17',
                    'rx_pin' => 'GPIO16',
                    'baud_rate' => 2000000,
                    'data_bits' => 8,
                    'parity' => 'none',
                    'stop_bits' => 1,
                ],
            ],
            'libraries' => [],
        ]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'Audio-enabled firmware requires a project-selected custom',
        );

        iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $this->createConfiguration(),
                $snapshot,
            ),
        );
    }

    public function testAudioFirmwareManifestUsesTheExactSelectedLibraryVersion(): void
    {
        $audioHeader = "#pragma once\n";
        $audioImplementation = "void audioLibraryFunction() {}\n";

        $libraryId = '11111111-1111-4111-8111-111111111111';
        $versionId = '22222222-2222-4222-8222-222222222222';

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => 'project-test',
            'device_id' => 'device-test',
            'features' => [
                ['feature_code' => 'INTERNET_RADIO'],
            ],
            'communications' => [
                [
                    'connection_id' => '33333333-3333-4333-8333-333333333333',
                    'remote_device_id' => '44444444-4444-4444-8444-444444444444',
                    'role' => 'target',
                    'protocol' => 'UART',
                    'communication_mode' => 'UART_RX_COMMANDS',
                    'tx_pin' => 'GPIO17',
                    'rx_pin' => 'GPIO16',
                    'baud_rate' => 2000000,
                    'data_bits' => 8,
                    'parity' => 'none',
                    'stop_bits' => 1,
                ],
            ],
            'libraries' => [
                [
                    'library_id' => $libraryId,
                    'library_name' => 'ESP32-audioI2S Modified',
                    'version_id' => $versionId,
                    'version' => '2.3.0-custom.1',
                    'archive_storage_key' => $libraryId . '/' . $versionId . '/archive.zip',
                    'archive_sha256' => str_repeat('a', 64),
                    'files' => [
                        [
                            'path' => 'src/Audio.h',
                            'size' => strlen($audioHeader),
                            'sha256' => hash('sha256', $audioHeader),
                        ],
                        [
                            'path' => 'src/Audio.cpp',
                            'size' => strlen($audioImplementation),
                            'sha256' => hash('sha256', $audioImplementation),
                        ],
                    ],
                ],
            ],
        ]);

        $files = iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $this->createConfiguration(),
                $snapshot,
            ),
        );

        $filesByPath = [];

        foreach ($files as $file) {
            $filesByPath[$file->getPath()] = $file->getContent();
        }

        $manifest = json_decode(
            $filesByPath['omni-firmware-manifest.json'],
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        self::assertSame($libraryId, $manifest['libraries'][0]['library_id']);
        self::assertSame($versionId, $manifest['libraries'][0]['version_id']);
        self::assertSame('2.3.0-custom.1', $manifest['libraries'][0]['version']);
        self::assertSame(
            'lib/omni-user-' . $libraryId,
            $manifest['libraries'][0]['target_directory'],
        );

        self::assertStringNotContainsString(
            'lib_deps',
            $filesByPath['platformio.ini'],
        );
    }

    public function testAudioLibraryMustContainAudioHeaderAndImplementationTogether(): void
    {
        $libraryId = '11111111-1111-4111-8111-111111111111';
        $versionId = '22222222-2222-4222-8222-222222222222';

        $header = "#pragma once\n";
        $implementation = "void unrelatedFunction() {}\n";

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => 'project-test',
            'device_id' => 'device-test',
            'features' => [
                ['feature_code' => 'INTERNET_RADIO'],
            ],
            'communications' => [
                [
                    'connection_id' => '33333333-3333-4333-8333-333333333333',
                    'remote_device_id' => '44444444-4444-4444-8444-444444444444',
                    'role' => 'target',
                    'protocol' => 'UART',
                    'communication_mode' => 'UART_RX_COMMANDS',
                    'tx_pin' => 'GPIO17',
                    'rx_pin' => 'GPIO16',
                    'baud_rate' => 2000000,
                    'data_bits' => 8,
                    'parity' => 'none',
                    'stop_bits' => 1,
                ],
            ],
            'libraries' => [
                [
                    'library_id' => $libraryId,
                    'library_name' => 'Incomplete Audio Library',
                    'version_id' => $versionId,
                    'version' => '1.0.0',
                    'archive_sha256' => str_repeat('a', 64),
                    'files' => [
                        [
                            'path' => 'src/Audio.h',
                            'size' => strlen($header),
                            'sha256' => hash('sha256', $header),
                        ],
                        [
                            'path' => 'src/other/Unrelated.cpp',
                            'size' => strlen($implementation),
                            'sha256' => hash('sha256', $implementation),
                        ],
                    ],
                ],
            ],
        ]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'Audio-enabled firmware requires a project-selected custom',
        );

        iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $this->createConfiguration(),
                $snapshot,
            ),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItUsesTheExactPlatformVersionAndFlashCapacityFromConfiguration(): void
    {
        $generator = new Esp32ArduinoSourceGenerator();

        $files = iterator_to_array(
            $generator->generate(
                $this->createConfiguration(
                    options: [
                        'platform_version' => '7.0.1',
                        'flash_capacity_mb' => 4,
                        'maximum_application_partition_bytes' => 2097152,
                    ],
                ),
                $this->createSnapshot(),
            ),
        );

        $platformIo = null;

        foreach ($files as $file) {
            if ($file->getPath() === 'platformio.ini') {
                $platformIo = $file->getContent();
                break;
            }
        }

        self::assertIsString($platformIo);
        self::assertStringContainsString(
            'platform = espressif32@7.0.1',
            $platformIo,
        );
        self::assertStringContainsString(
            'board_build.flash_size = 4MB',
            $platformIo,
        );
        self::assertStringContainsString(
            '-DCONFIG_ESPTOOLPY_FLASHSIZE_4MB',
            $platformIo,
        );
        self::assertStringNotContainsString(
            'board_upload.maximum_size = 16777216',
            $platformIo,
        );
    }

    public function testItRejectsMissingFlashCapacity(): void
    {
        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
            'platformio',
            'arduino',
            [
                'platform_version' => '7.1.2',
            ],
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'does not contain a supported physical flash capacity',
        );

        iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $configuration,
                $this->createSnapshot(),
            ),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnInvalidPlatformVersion(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'does not contain a valid PlatformIO platform version',
        );

        iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $this->createConfiguration(
                    options: [
                        'platform_version' => 'latest',
                    ],
                ),
                $this->createSnapshot(),
            ),
        );
    }

    public function testItUsesFlashSettingsAndMonitorSpeedFromImmutableConfiguration(): void
    {
        $configuration = $this->createConfiguration(
            options: [
                'flash_mode' => 'qio',
                'flash_frequency' => '80000000L',
                'monitor_speed' => 2000000,
            ],
        );

        $files = iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $configuration,
                $this->createSnapshot(),
            ),
        );

        $filesByPath = [];

        foreach ($files as $file) {
            $filesByPath[$file->getPath()] = $file->getContent();
        }

        self::assertStringContainsString('board_build.flash_mode = qio', $filesByPath['platformio.ini']);
        self::assertStringContainsString('board_build.f_flash = 80000000L', $filesByPath['platformio.ini']);
        self::assertStringContainsString('monitor_speed = 2000000', $filesByPath['platformio.ini']);
        self::assertStringContainsString('Serial.begin(2000000);', $filesByPath['src/main.cpp']);
        self::assertStringNotContainsString('Serial.begin(115200);', $filesByPath['src/main.cpp']);
    }

    public function testItRejectsMissingFlashMode(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('supported flash mode');

        $configuration = $this->createConfiguration(
            options: ['flash_mode' => null],
        );

        iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $configuration,
                $this->createSnapshot(),
            ),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsMissingFlashFrequency(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('supported flash frequency');

        $configuration = $this->createConfiguration(
            options: ['flash_frequency' => null],
        );

        iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $configuration,
                $this->createSnapshot(),
            ),
        );
    }

    public function testItRejectsUnsupportedFlashFrequency(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('supported flash frequency');

        $configuration = $this->createConfiguration(
            options: ['flash_frequency' => '12345678L'],
        );

        iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $configuration,
                $this->createSnapshot(),
            ),
        );
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsMissingMonitorSpeed(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('serial monitor speed');

        $configuration = $this->createConfiguration(
            options: ['monitor_speed' => null],
        );

        iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $configuration,
                $this->createSnapshot(),
            ),
        );
    }

    public function testItRejectsInvalidMonitorSpeed(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('serial monitor speed');

        $configuration = $this->createConfiguration(
            options: ['monitor_speed' => 0],
        );

        iterator_to_array(
            (new Esp32ArduinoSourceGenerator())->generate(
                $configuration,
                $this->createSnapshot(),
            ),
        );
    }
}
