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
            ['board' => 'esp32dev'],
        );

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => $firmware->getProjectId(),
            'device_id' => $firmware->getDeviceId(),
            'features' => [],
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
        self::assertArrayHasKey('media_box_16MB.csv', $storedFiles);
        self::assertArrayHasKey('src/main.cpp', $storedFiles);
        self::assertArrayHasKey('omni-firmware-manifest.json', $storedFiles);
        self::assertArrayHasKey('include/omni/communication/uart_config.hpp', $storedFiles);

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
