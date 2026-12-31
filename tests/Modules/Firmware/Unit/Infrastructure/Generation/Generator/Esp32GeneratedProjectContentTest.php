<?php


declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32ArduinoSourceGenerator;
use App\Modules\Firmware\Infrastructure\Generation\Generator\FirmwareFeatureSourceGeneratorRouter;
use App\Modules\Firmware\Infrastructure\Generation\Generator\FirmwareSourceGeneratorRouter;
use App\Modules\Firmware\Infrastructure\Generation\Generator\InternetRadioFeatureSourceGenerator;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Mp3PlayerFeatureSourceGenerator;
use PHPUnit\Framework\TestCase;

final class Esp32GeneratedProjectContentTest extends TestCase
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

    public function testItGeneratesACompleteEsp32InternetRadioProject(): void
    {
        $configuration = $this->createConfiguration();

        $snapshot = $this->createSnapshot([
            $this->createInternetRadioFeature(),
        ]);

        $generator = new FirmwareSourceGeneratorRouter(
            [new Esp32ArduinoSourceGenerator()],
            new FirmwareFeatureSourceGeneratorRouter([
                new InternetRadioFeatureSourceGenerator(),
            ]),
        );

        $filesByPath = $this->generateFiles($generator, $configuration, $snapshot);

        self::assertCount(18, $filesByPath);

        self::assertArrayHasKey('platformio.ini', $filesByPath);
        self::assertArrayHasKey('omni-partitions.csv', $filesByPath);
        self::assertArrayHasKey('src/main.cpp', $filesByPath);
        self::assertArrayHasKey('omni-firmware-manifest.json', $filesByPath);
        self::assertArrayHasKey('include/omni/features/internet_radio_config.hpp', $filesByPath,);
        self::assertArrayHasKey('include/omni/communication/uart_config.hpp', $filesByPath,);

        $this->assertPlatformIoConfiguration($filesByPath['platformio.ini']);

        $mainSource = $filesByPath['src/main.cpp'];

        self::assertStringContainsString(
            '#include <omni/features/internet_radio_config.hpp>',
            $mainSource,
        );
        self::assertStringNotContainsString(
            '#include <omni/features/mp3_player_config.hpp>',
            $mainSource,
        );
        self::assertStringContainsString('void setup()', $mainSource);
        self::assertStringContainsString('void loop()', $mainSource);

        $radioConfiguration = $filesByPath[
        'include/omni/features/internet_radio_config.hpp'
        ];

        self::assertStringContainsString('namespace InternetRadio', $radioConfiguration);
        self::assertStringContainsString('STREAM_URL', $radioConfiguration);
        self::assertStringContainsString(
            'https://example.com/radio-stream',
            $radioConfiguration,
        );

        $this->assertManifest($filesByPath['omni-firmware-manifest.json'], $snapshot);
    }

    public function testItGeneratesBothInternetRadioAndMp3PlayerFeatures(): void
    {
        $configuration = $this->createConfiguration();

        $snapshot = $this->createSnapshot([
            $this->createInternetRadioFeature(),
            $this->createMp3PlayerFeature(),
        ]);

        $generator = new FirmwareSourceGeneratorRouter(
            [new Esp32ArduinoSourceGenerator()],
            new FirmwareFeatureSourceGeneratorRouter([
                new InternetRadioFeatureSourceGenerator(),
                new Mp3PlayerFeatureSourceGenerator(),
            ]),
        );

        $filesByPath = $this->generateFiles($generator, $configuration, $snapshot);

        self::assertCount(21, $filesByPath);

        self::assertArrayHasKey(
            'include/omni/features/internet_radio_config.hpp',
            $filesByPath,
        );
        self::assertArrayHasKey(
            'include/omni/features/mp3_player_config.hpp',
            $filesByPath,
        );

        self::assertArrayHasKey(
            'include/omni/communication/uart_config.hpp',
            $filesByPath,
        );

        $mainSource = $filesByPath['src/main.cpp'];

        self::assertStringContainsString(
            '#include <omni/features/internet_radio_config.hpp>',
            $mainSource,
        );
        self::assertStringContainsString(
            '#include <omni/features/mp3_player_config.hpp>',
            $mainSource,
        );

        $radioConfiguration = $filesByPath[
        'include/omni/features/internet_radio_config.hpp'
        ];

        self::assertStringContainsString(
            'https://example.com/radio-stream',
            $radioConfiguration,
        );

        $mp3Configuration = $filesByPath[
        'include/omni/features/mp3_player_config.hpp'
        ];

        self::assertStringContainsString('namespace Mp3Player', $mp3Configuration);
        self::assertStringContainsString('192.168.1.50', $mp3Configuration);
        self::assertStringContainsString('SD_SERVER_PORT', $mp3Configuration);
        self::assertStringContainsString('8080', $mp3Configuration);
        self::assertStringContainsString('/Music', $mp3Configuration);
        self::assertStringContainsString('/mp3', $mp3Configuration);
        self::assertStringContainsString('/music/list', $mp3Configuration);

        $this->assertManifest($filesByPath['omni-firmware-manifest.json'], $snapshot);
    }

    private function createConfiguration(): FirmwareGenerationConfiguration
    {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
            'platformio',
            'arduino',
            [
                'board' => 'esp32dev',
                'platform_version' => '7.1.2',
                'flash_capacity_mb' => 16,
                'maximum_application_partition_bytes' => 6291456,
                'flash_mode' => 'dio',
                'flash_frequency' => '40000000L',
                'monitor_speed' => 115200,
            ],
            FirmwarePartitionTableConfiguration::customCsv(
                self::PARTITION_CSV,
            ),
        );
    }

    /**
     * @param list<array<string, mixed>> $features
     */
    /**
     * @param list<array<string, mixed>> $features
     */
    private function createSnapshot(array $features): FirmwareGenerationSnapshot
    {
        $featureCodes = array_column($features, 'feature_code');

        $hasAudioFeature = array_intersect(
                ['INTERNET_RADIO', 'MP3_PLAYER'],
                $featureCodes,
            ) !== [];

        return new FirmwareGenerationSnapshot([
            'features' => $features,
            'communications' => [
                [
                    'connection_id' => 'connection-001',
                    'remote_device_id' => '33333333-3333-4333-8333-333333333333',
                    'role' => 'source',
                    'protocol' => 'UART',
                    'communication_mode' => 'full_duplex',
                    'tx_pin' => 'GPIO14',
                    'rx_pin' => 'GPIO13',
                    'baud_rate' => 2_000_000,
                    'data_bits' => 8,
                    'parity' => 'none',
                    'stop_bits' => 1,
                ],
            ],
            'libraries' => $hasAudioFeature
                ? [$this->selectedAudioLibrary()]
                : [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function createInternetRadioFeature(): array
    {
        return [
            'feature_definition_id' => '22222222-2222-4222-8222-222222222222',
            'feature_code' => 'INTERNET_RADIO',
            'configuration_schema_version' => 1,
            'status' => 'valid',
            'position' => 0,
            'parameters' => [
                [
                    'parameter_definition_id' => '33333333-3333-4333-8333-333333333333',
                    'parameter_code' => 'STREAM_URL',
                    'value' => 'https://example.com/radio-stream',
                ],
            ],
            'device_assignments' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function createMp3PlayerFeature(): array
    {
        return [
            'feature_definition_id' => '44444444-4444-4444-8444-444444444444',
            'feature_code' => 'MP3_PLAYER',
            'configuration_schema_version' => 1,
            'status' => 'valid',
            'position' => 1,
            'parameters' => [
                [
                    'parameter_definition_id' => '55555555-5555-4555-8555-555555555555',
                    'parameter_code' => 'SD_SERVER_IP',
                    'value' => '192.168.1.50',
                ],
                [
                    'parameter_definition_id' => '66666666-6666-4666-8666-666666666666',
                    'parameter_code' => 'SD_SERVER_PORT',
                    'value' => 8080,
                ],
                [
                    'parameter_definition_id' => '77777777-7777-4777-8777-777777777777',
                    'parameter_code' => 'MUSIC_DIRECTORY',
                    'value' => '/Music',
                ],
                [
                    'parameter_definition_id' => '88888888-8888-4888-8888-888888888888',
                    'parameter_code' => 'API_FILE_ENDPOINT',
                    'value' => '/mp3',
                ],
                [
                    'parameter_definition_id' => '99999999-9999-4999-8999-999999999999',
                    'parameter_code' => 'API_LIST_ENDPOINT',
                    'value' => '/music/list',
                ],
                [
                    'parameter_definition_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    'parameter_code' => 'API_OPEN_ENDPOINT',
                    'value' => '/music/open',
                ],
                [
                    'parameter_definition_id' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
                    'parameter_code' => 'API_CLOSE_ENDPOINT',
                    'value' => '/music/close',
                ],
                [
                    'parameter_definition_id' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc',
                    'parameter_code' => 'API_STATUS_ENDPOINT',
                    'value' => '/music/status',
                ],
                [
                    'parameter_definition_id' => 'dddddddd-dddd-4ddd-8ddd-dddddddddddd',
                    'parameter_code' => 'API_SERVER_STATUS_ENDPOINT',
                    'value' => '/status',
                ],
            ],
            'device_assignments' => [],
        ];
    }

    /**
     * @param array<string, string> $filesByPath
     */
    private function assertPlatformIoConfiguration(string $platformIo): void
    {
        self::assertStringContainsString('platform = espressif32', $platformIo);
        self::assertStringContainsString('board = esp32dev', $platformIo);
        self::assertStringContainsString('framework = arduino', $platformIo);
        self::assertStringContainsString('monitor_speed = 115200', $platformIo);
        self::assertStringContainsString('board_build.partitions = omni-partitions.csv', $platformIo,);
        self::assertStringContainsString('board_upload.maximum_size = 6291456', $platformIo,);
        self::assertStringContainsString('lib_dir = lib', $platformIo);
        self::assertStringContainsString('-DBOARD_HAS_PSRAM', $platformIo);
        self::assertStringContainsString('-Iinclude', $platformIo);
        self::assertStringNotContainsString('lib_deps', $platformIo);
        self::assertStringNotContainsString('esphome/ESP32-audioI2S', $platformIo,);
    }

    private function assertManifest(string $manifest, FirmwareGenerationSnapshot $snapshot,): void {

        self::assertJson($manifest);

        self::assertStringContainsString(
            $snapshot->getChecksum(),
            $manifest,
        );
    }

    /**
     * @return array<string, string>
     */
    private function generateFiles(
        FirmwareSourceGeneratorRouter $generator,
        FirmwareGenerationConfiguration $configuration,
        FirmwareGenerationSnapshot $snapshot,
    ): array {
        $filesByPath = [];

        foreach ($generator->generate($configuration, $snapshot) as $file) {
            self::assertArrayNotHasKey(
                $file->getPath(),
                $filesByPath,
                sprintf('Duplicate generated file: %s', $file->getPath()),
            );

            $filesByPath[$file->getPath()] = $file->getContent();
        }

        return $filesByPath;
    }

    /**
     * @return array<string, mixed>
     */
    private function selectedAudioLibrary(): array
    {
        $header = '#pragma once' . "\n";
        $implementation = '#include "Audio.h"' . "\n";

        return [
            'library_id' => '11111111-1111-4111-8111-111111111111',
            'library_name' => 'ESP32-audioI2S',
            'version_id' => '22222222-2222-4222-8222-222222222222',
            'version' => '2.3.0',
            'archive_storage_key' => '11111111-1111-4111-8111-111111111111/22222222-2222-4222-8222-222222222222/archive.zip',
            'archive_sha256' => hash('sha256', 'test-audio-library-archive'),
            'files' => [
                [
                    'path' => 'ESP32-audioI2S/src/Audio.h',
                    'size' => strlen($header),
                    'sha256' => hash('sha256', $header),
                ],
                [
                    'path' => 'ESP32-audioI2S/src/Audio.cpp',
                    'size' => strlen($implementation),
                    'sha256' => hash('sha256', $implementation),
                ],
            ],
        ];
    }
}
