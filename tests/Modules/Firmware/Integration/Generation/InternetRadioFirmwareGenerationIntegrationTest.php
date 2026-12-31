<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Integration\Generation;

use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareFeatureSourceGeneratorInterface;
use App\Modules\Firmware\Application\Contract\FirmwareGenerationContextProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareLibrarySourceProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareSourceGeneratorInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\Service\FirmwareGenerationHeartbeatService;
use App\Modules\Firmware\Application\Service\FirmwareGenerationService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32ArduinoSourceGenerator;
use App\Modules\Firmware\Infrastructure\Generation\Generator\FirmwareFeatureSourceGeneratorRouter;
use App\Modules\Firmware\Infrastructure\Generation\Generator\FirmwareSourceGeneratorRouter;
use App\Modules\Firmware\Infrastructure\Generation\Generator\InternetRadioFeatureSourceGenerator;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use PHPUnit\Framework\TestCase;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;

final class InternetRadioFirmwareGenerationIntegrationTest extends TestCase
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

    /**
     * @throws \Throwable
     */
    public function testItStoresBaseAndInternetRadioFeatureFiles(): void
    {
        $projectId = '11111111-1111-4111-8111-111111111111';
        $deviceId = '22222222-2222-4222-8222-222222222222';

        $firmware = Firmware::create(
            $projectId,
            $deviceId,
            'Internet Radio Firmware',
            new FirmwareVersion('1.0.0'),
        );

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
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

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => $projectId,
            'device_id' => $deviceId,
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
            'libraries' => [
                $this->selectedAudioLibrary(),
            ],
            'features' => [
                [
                    'feature_definition_id' => '33333333-3333-4333-8333-333333333333',
                    'feature_code' => 'INTERNET_RADIO',
                    'configuration_schema_version' => 1,
                    'status' => 'draft',
                    'position' => 0,
                    'parameters' => [
                        [
                            'parameter_definition_id' => '44444444-4444-4444-8444-444444444444',
                            'parameter_code' => 'STREAM_URL',
                            'value' => 'https://example.com/radio-stream',
                        ],
                    ],
                    'device_assignments' => [],
                ],
            ],
        ]);

        $revision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $configuration,
        );

        $firmware->applyConfigurationRevision($revision);

        $attemptId = FirmwareGenerationAttemptId::generate();

        $attempt = FirmwareGenerationAttempt::create(
            $firmware->getId(),
            $revision->getId(),
            $snapshot,
            $attemptId,
        );

        $firmware->queueGeneration(
            $configuration,
            $snapshot,
            $attemptId,
        );

        $repository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $artifactStorage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $librarySourceProvider = $this->createMock(FirmwareLibrarySourceProviderInterface::class);

        $header = '#pragma once' . "\n";
        $implementation = '#include "Audio.h"' . "\n";

        $librarySourceProvider
            ->expects(self::once())
            ->method('provide')
            ->with($snapshot)
            ->willReturn([
                new FirmwareSourceFile(
                    'lib/omni-user-11111111-1111-4111-8111-111111111111/ESP32-audioI2S/src/Audio.h',
                    $header,
                ),
                new FirmwareSourceFile(
                    'lib/omni-user-11111111-1111-4111-8111-111111111111/ESP32-audioI2S/src/Audio.cpp',
                    $implementation,
                ),
            ]);

        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $repository
            ->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $repository
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $repository
            ->method('save')
            ->willReturnCallback(
                static function (Firmware $savedFirmware): void {
                },
            );

        $attemptRepository
            ->method('findByIdForUpdate')
            ->with($attemptId->getValue())
            ->willReturn($attempt);

        $attemptRepository
            ->method('save')
            ->willReturnCallback(
                static function (FirmwareGenerationAttempt $savedAttempt): void {
                },
            );

        $contextProvider
            ->expects(self::never())
            ->method('createSnapshot');

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $storedFiles = [];

        $artifactStorage
            ->expects(self::once())
            ->method('acquireWorkerLock')
            ->with($firmware->getId(), $attemptId->getValue())
            ->willReturn(true);

        $artifactStorage
            ->method('store')
            ->willReturnCallback(
                static function (
                    string $firmwareId,
                    string $attemptId,
                    FirmwareSourceFile $file,
                ) use (&$storedFiles): void {
                    $storedFiles[$file->getPath()] = $file;
                },
            );

        $artifactStorage
            ->expects(self::once())
            ->method('releaseWorkerLock');

        $featureRouter = new FirmwareFeatureSourceGeneratorRouter([
            new InternetRadioFeatureSourceGenerator(),
        ]);

        $sourceGenerator = new FirmwareSourceGeneratorRouter(
            [new Esp32ArduinoSourceGenerator()],
            $featureRouter,
        );

        $heartbeatService = new FirmwareGenerationHeartbeatService(
            $repository,
            $transaction,
            $attemptRepository,
        );

        $generationService = new FirmwareGenerationService(
            $repository,
            $contextProvider,
            $sourceGenerator,
            $librarySourceProvider,
            $artifactStorage,
            $heartbeatService,
            $transaction,
            $this->createPlatformLookup(),
            $attemptRepository,
            $revisionRepository,
        );

        $result = $generationService->generate(
            $firmware->getId(),
            $configuration,
            $attemptId,
        );

        self::assertSame($firmware, $result);
        self::assertSame(FirmwareStatus::GENERATED, $result->getStatus());
        self::assertSame('GENERATED', $attempt->getStatus()->value);

        self::assertArrayHasKey('platformio.ini', $storedFiles);
        self::assertArrayHasKey('omni-partitions.csv', $storedFiles);
        self::assertSame(self::PARTITION_CSV, $storedFiles['omni-partitions.csv']->getContent(),);
        self::assertArrayHasKey('src/main.cpp', $storedFiles);
        self::assertArrayHasKey('omni-firmware-manifest.json', $storedFiles);
        self::assertArrayHasKey('include/omni/features/internet_radio_config.hpp', $storedFiles);
        self::assertArrayHasKey('lib/omni-user-11111111-1111-4111-8111-111111111111/ESP32-audioI2S/src/Audio.h', $storedFiles);
        self::assertArrayHasKey('lib/omni-user-11111111-1111-4111-8111-111111111111/ESP32-audioI2S/src/Audio.cpp', $storedFiles);

        self::assertStringContainsString(
            'https://example.com/radio-stream',
            $storedFiles['include/omni/features/internet_radio_config.hpp']->getContent(),
        );
    }

    private function createPlatformLookup(): PlatformLookupInterface
    {
        $platformLookup = $this->createMock(PlatformLookupInterface::class);

        $platformLookup
            ->method('exists')
            ->willReturn(true);

        $platformLookup
            ->method('isSelectable')
            ->willReturn(true);

        return $platformLookup;
    }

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
