<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Application\Contract\FirmwareFeatureSourceGeneratorInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTargetSourceGeneratorInterface;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32ArduinoSourceGenerator;
use App\Modules\Firmware\Infrastructure\Generation\Generator\FirmwareFeatureSourceGeneratorRouter;
use App\Modules\Firmware\Infrastructure\Generation\Generator\FirmwareSourceGeneratorRouter;
use App\Modules\Firmware\Infrastructure\Generation\Generator\InternetRadioFeatureSourceGenerator;
use DomainException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class FirmwareSourceGeneratorRouterTest extends TestCase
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
        string $platformCode = 'esp32',
        string $targetCode = 'esp32',
    ): FirmwareGenerationConfiguration {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            $platformCode,
            $targetCode,
            'platformio',
            'arduino',
            [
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

    private function createSnapshot(
        array $features = [],
    ): FirmwareGenerationSnapshot {
        $featureCodes = array_column($features, 'feature_code');

        $hasAudioFeature = array_intersect(
                ['INTERNET_RADIO', 'MP3_PLAYER'],
                $featureCodes,
            ) !== [];

        return new FirmwareGenerationSnapshot([
            'project_id' => 'project-test',
            'device_id' => 'device-test',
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

    private function createFeatureRouter(
        iterable $generators = [],
    ): FirmwareFeatureSourceGeneratorRouter {
        return new FirmwareFeatureSourceGeneratorRouter($generators);
    }

    public function testItDelegatesToTheOnlyCompatibleGenerator(): void
    {
        $configuration = $this->createConfiguration();
        $snapshot = $this->createSnapshot();

        $sourceFile = new FirmwareSourceFile(
            'src/main.cpp',
            'void setup() {}',
        );

        $generator = $this->createMock(
            FirmwareTargetSourceGeneratorInterface::class,
        );

        $generator
            ->expects(self::once())
            ->method('supports')
            ->with($configuration)
            ->willReturn(true);

        $generator
            ->expects(self::once())
            ->method('generate')
            ->with($configuration, $snapshot)
            ->willReturn([$sourceFile]);

        $router = new FirmwareSourceGeneratorRouter(
            [$generator],
            $this->createFeatureRouter(),
        );

        $result = $router->generate($configuration, $snapshot);

        self::assertSame([$sourceFile], $result);
    }

    public function testItSelectsTheMatchingGeneratorAmongSeveralGenerators(): void
    {
        $configuration = $this->createConfiguration();
        $snapshot = $this->createSnapshot();

        $unsupportedGenerator = $this->createMock(
            FirmwareTargetSourceGeneratorInterface::class,
        );

        $unsupportedGenerator
            ->expects(self::once())
            ->method('supports')
            ->with($configuration)
            ->willReturn(false);

        $matchingGenerator = $this->createMock(
            FirmwareTargetSourceGeneratorInterface::class,
        );

        $matchingGenerator
            ->expects(self::once())
            ->method('supports')
            ->with($configuration)
            ->willReturn(true);

        $matchingGenerator
            ->expects(self::once())
            ->method('generate')
            ->with($configuration, $snapshot)
            ->willReturn([]);

        $router = new FirmwareSourceGeneratorRouter(
            [
                $unsupportedGenerator,
                $matchingGenerator,
            ],
            $this->createFeatureRouter(),
        );

        self::assertSame(
            [],
            $router->generate($configuration, $snapshot),
        );
    }

    public function testItRejectsAnUnsupportedConfiguration(): void
    {
        $configuration = $this->createConfiguration();
        $snapshot = $this->createSnapshot();

        $generator = $this->createMock(
            FirmwareTargetSourceGeneratorInterface::class,
        );

        $generator
            ->expects(self::once())
            ->method('supports')
            ->with($configuration)
            ->willReturn(false);

        $generator
            ->expects(self::never())
            ->method('generate');

        $router = new FirmwareSourceGeneratorRouter(
            [$generator],
            $this->createFeatureRouter(),
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'No firmware generator supports target "esp32" on platform "esp32".',
        );

        $router->generate($configuration, $snapshot);
    }

    public function testItRejectsMultipleCompatibleGenerators(): void
    {
        $configuration = $this->createConfiguration();
        $snapshot = $this->createSnapshot();

        $firstGenerator = $this->createMock(
            FirmwareTargetSourceGeneratorInterface::class,
        );

        $firstGenerator
            ->expects(self::once())
            ->method('supports')
            ->with($configuration)
            ->willReturn(true);

        $firstGenerator
            ->expects(self::never())
            ->method('generate');

        $secondGenerator = $this->createMock(
            FirmwareTargetSourceGeneratorInterface::class,
        );

        $secondGenerator
            ->expects(self::once())
            ->method('supports')
            ->with($configuration)
            ->willReturn(true);

        $secondGenerator
            ->expects(self::never())
            ->method('generate');

        $router = new FirmwareSourceGeneratorRouter(
            [
                $firstGenerator,
                $secondGenerator,
            ],
            $this->createFeatureRouter(),
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'Multiple firmware generators support platform "esp32" and target "esp32".',
        );

        $router->generate($configuration, $snapshot);
    }

    public function testItSupportsAnEmptyGeneratorCollection(): void
    {
        $router = new FirmwareSourceGeneratorRouter(
            [],
            $this->createFeatureRouter(),
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'No firmware generator supports target "esp32" on platform "esp32".',
        );

        $router->generate(
            $this->createConfiguration(),
            $this->createSnapshot(),
        );
    }

    /**
     * Verifies that target and selected feature files are merged.
     */
    public function testItCombinesEsp32FilesWithInternetRadioFeatureFiles(): void
    {
        $configuration = $this->createConfiguration();

        $snapshot = $this->createSnapshot([
            [
                'feature_definition_id' => 'feature-test',
                'feature_code' => 'INTERNET_RADIO',
                'configuration_schema_version' => 1,
                'status' => 'draft',
                'position' => 0,
                'parameters' => [
                    [
                        'parameter_definition_id' => 'parameter-test',
                        'parameter_code' => 'STREAM_URL',
                        'value' => 'https://example.com/radio-stream',
                    ],
                ],
                'device_assignments' => [],
            ],
        ]);

        $targetGenerator = new Esp32ArduinoSourceGenerator();
        $featureGenerator = new InternetRadioFeatureSourceGenerator();

        $featureRouter = $this->createFeatureRouter([
            $featureGenerator,
        ]);

        $router = new FirmwareSourceGeneratorRouter(
            [$targetGenerator],
            $featureRouter,
        );

        $sourceFiles = $router->generate($configuration, $snapshot);

        $paths = array_map(
            static fn (FirmwareSourceFile $file): string => $file->getPath(),
            $sourceFiles,
        );

        self::assertContains('platformio.ini', $paths);
        self::assertContains('src/main.cpp', $paths);
        self::assertContains('omni-firmware-manifest.json', $paths);
        self::assertContains('omni-partitions.csv', $paths);
        self::assertContains(
            'include/omni/features/internet_radio_config.hpp',
            $paths,
        );

        $radioHeader = null;

        foreach ($sourceFiles as $sourceFile) {
            if (
                $sourceFile->getPath()
                === 'include/omni/features/internet_radio_config.hpp'
            ) {
                $radioHeader = $sourceFile;
                break;
            }
        }

        self::assertNotNull($radioHeader);
        self::assertStringContainsString(
            'https://example.com/radio-stream',
            $radioHeader->getContent(),
        );
    }

    /**
     * Verifies that projects without selected features receive only base files.
     */
    public function testItGeneratesOnlyBaseFilesWhenNoFeatureIsSelected(): void
    {
        $configuration = $this->createConfiguration();
        $snapshot = $this->createSnapshot();

        $router = new FirmwareSourceGeneratorRouter(
            [new Esp32ArduinoSourceGenerator()],
            $this->createFeatureRouter([
                new InternetRadioFeatureSourceGenerator(),
            ]),
        );

        $sourceFiles = $router->generate($configuration, $snapshot);

        $paths = array_map(
            static fn (FirmwareSourceFile $file): string => $file->getPath(),
            $sourceFiles,
        );

        self::assertContains('platformio.ini', $paths);
        self::assertContains('src/main.cpp', $paths);
        self::assertContains('omni-firmware-manifest.json', $paths);
        self::assertContains('omni-partitions.csv', $paths);


        self::assertNotContains('include/omni/features/internet_radio_config.hpp', $paths,);

        self::assertCount(5, $sourceFiles);
    }

    /**
     * Verifies that duplicate paths between target and feature generators fail.
     */
    public function testItRejectsDuplicatePathsBetweenTargetAndFeatureGenerators(): void
    {
        $configuration = $this->createConfiguration();

        $snapshot = $this->createSnapshot([
            [
                'feature_definition_id' => 'feature-test',
                'feature_code' => 'INTERNET_RADIO',
                'configuration_schema_version' => 1,
                'status' => 'draft',
                'position' => 0,
                'parameters' => [
                    [
                        'parameter_definition_id' => 'parameter-test',
                        'parameter_code' => 'STREAM_URL',
                        'value' => 'https://example.com/radio-stream',
                    ],
                ],
                'device_assignments' => [],
            ],
        ]);

        $targetGenerator = $this->createMock(
            FirmwareTargetSourceGeneratorInterface::class,
        );

        $targetGenerator
            ->method('supports')
            ->willReturn(true);

        $targetGenerator
            ->method('generate')
            ->willReturn([
                new FirmwareSourceFile(
                    'src/main.cpp',
                    'Target source',
                ),
            ]);

        $duplicateFeatureGenerator = new class implements FirmwareFeatureSourceGeneratorInterface {
            public function supports(array $feature): bool
            {
                return ($feature['feature_code'] ?? null) === 'INTERNET_RADIO';
            }

            public function generate(
                array $feature,
                FirmwareGenerationConfiguration $configuration,
                FirmwareGenerationSnapshot $snapshot,
            ): iterable {
                yield new FirmwareSourceFile(
                    'src/main.cpp',
                    'Duplicate feature source',
                );
            }
        };

        $featureRouter = $this->createFeatureRouter([
            $duplicateFeatureGenerator,
        ]);

        $router = new FirmwareSourceGeneratorRouter(
            [$targetGenerator],
            $featureRouter,
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            'Multiple firmware generators produced the same source path "src/main.cpp".',
        );

        $router->generate($configuration, $snapshot);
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
