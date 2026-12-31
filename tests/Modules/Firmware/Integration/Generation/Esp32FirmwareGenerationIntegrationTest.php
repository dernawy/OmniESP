<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Integration\Generation;

use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareGenerationContextProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareLibrarySourceProviderInterface;
use App\Modules\Firmware\Application\Service\FirmwareGenerationHeartbeatService;
use App\Modules\Firmware\Application\Service\FirmwareGenerationService;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\Firmware\Infrastructure\Generation\Generator\Esp32ArduinoSourceGenerator;
use App\Modules\Firmware\Infrastructure\Generation\Generator\FirmwareSourceGeneratorRouter;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;

final class Esp32FirmwareGenerationIntegrationTest extends TestCase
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
    public function testItGeneratesEsp32FirmwareThroughTheCompleteGenerationPipeline(): void
    {
        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'ESP32 integration test',
            new FirmwareVersion('1.0.0'),
        );

        $configuration = new FirmwareGenerationConfiguration(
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

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => $firmware->getProjectId(),
            'device_id' => $firmware->getDeviceId(),
            'features' => [],
            'generation_configuration' => $configuration->toArray(),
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

        $librarySourceProvider
            ->method('provide')
            ->with($snapshot)
            ->willReturn([]);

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

        $artifactStorage
            ->expects(self::once())
            ->method('acquireWorkerLock')
            ->with(
                $firmware->getId(),
                $attemptId->getValue(),
            )
            ->willReturn(true);

        $storedFiles = [];

        $artifactStorage
            ->expects(self::exactly(5))
            ->method('store')
            ->willReturnCallback(
                static function (
                    string $firmwareId,
                    string $attemptId,
                    FirmwareSourceFile $sourceFile,
                ) use (&$storedFiles): void {
                    $storedFiles[$sourceFile->getPath()] = $sourceFile->getContent();
                },
            );

        $artifactStorage
            ->expects(self::once())
            ->method('releaseWorkerLock');

        $generator = new Esp32ArduinoSourceGenerator();
        $router = new FirmwareSourceGeneratorRouter([$generator]);

        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $heartbeatService = new FirmwareGenerationHeartbeatService(
            $repository,
            $transaction,
            $attemptRepository,
        );

        $service = new FirmwareGenerationService(
            $repository,
            $contextProvider,
            $router,
            $librarySourceProvider,
            $artifactStorage,
            $heartbeatService,
            $transaction,
            $this->createPlatformLookup(),
            $attemptRepository,
            $revisionRepository,
        );

        $result = $service->generate(
            $firmware->getId(),
            $configuration,
            $attemptId,
        );

        self::assertSame($firmware, $result);
        self::assertSame('generated', $result->getStatus()->value);
        self::assertSame('GENERATED', $attempt->getStatus()->value);
        self::assertCount(5, $storedFiles);

        self::assertArrayHasKey('platformio.ini', $storedFiles);
        self::assertArrayHasKey('omni-partitions.csv', $storedFiles);
        self::assertSame(self::PARTITION_CSV, $storedFiles['omni-partitions.csv'],);
        self::assertArrayHasKey('src/main.cpp', $storedFiles);
        self::assertArrayHasKey('omni-firmware-manifest.json', $storedFiles);
        self::assertArrayHasKey('include/omni/communication/uart_config.hpp', $storedFiles);

        $manifest = json_decode(
            $storedFiles['omni-firmware-manifest.json'],
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        self::assertSame(
            $snapshot->getChecksum(),
            $manifest['snapshot_checksum'],
        );

        self::assertSame(
            hash('sha256', self::PARTITION_CSV),
            $manifest['partition_table']['sha256'],
        );

        self::assertSame(
            6291456,
            $manifest['partition_table']['maximum_application_partition_bytes'],
        );

        self::assertNotNull($result->getManifestChecksum());
        self::assertNotNull($result->getGeneratedAt());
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
}
