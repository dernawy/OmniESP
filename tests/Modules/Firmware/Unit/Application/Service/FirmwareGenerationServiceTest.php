<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Firmware\Application\Service\FirmwareGenerationHeartbeatService;
use App\Modules\Firmware\Application\Service\FirmwareGenerationService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\Firmware\Application\Contract\FirmwareGenerationContextProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareLibrarySourceProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareSourceGeneratorInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareGenerationServiceTest extends TestCase
{
    /**
     * @throws \Throwable
     */
    public function testItGeneratesAndPersistsFirmwareArtifacts(): void
    {
        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Generation test',
            new FirmwareVersion('1.0.0'),
        );

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'esp-idf',
            'esp-idf',
            [],
        );

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => $firmware->getProjectId(),
            'device_id' => $firmware->getDeviceId(),
            'features' => [],
        ]);

        $sourceFile = new FirmwareSourceFile(
            'src/main.cpp',
            'void setup() {}',
        );

        $repository = $this->createMock(FirmwareRepositoryInterface::class);
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $generator = $this->createMock(FirmwareSourceGeneratorInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $librarySourceProvider = $this->createMock(FirmwareLibrarySourceProviderInterface::class);
        $librarySourceProvider = $this->createMock(FirmwareLibrarySourceProviderInterface::class);
        $librarySourceProvider->method('provide')->willReturn([]);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);

        $platformLookup->expects(self::once())
            ->method('exists')
            ->with('esp32')
            ->willReturn(true);

        $contextProvider->expects(self::once())
            ->method('createSnapshot')
            ->with($firmware->getProjectId(), $firmware->getDeviceId())
            ->willReturn($snapshot);

        $generator->expects(self::once())
            ->method('generate')
            ->with($configuration, $snapshot)
            ->willReturn([$sourceFile]);

        $repository->expects(self::exactly(3))
            ->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $repository->expects(self::exactly(6))
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $repository->expects(self::exactly(7))
            ->method('save')
            ->with($firmware);

        $storage->expects(self::once())
            ->method('acquireWorkerLock')
            ->with(
                $firmware->getId(),
                self::isType('string'),
            )
            ->willReturn(true);

        $storage->expects(self::once())
            ->method('store')
            ->with(
                $firmware->getId(),
                self::isType('string'),
                $sourceFile,
            );

        $storage->expects(self::once())
            ->method('releaseWorkerLock')
            ->with(
                $firmware->getId(),
                self::isType('string'),
            );

        $storage->expects(self::never())->method('delete');

        $transaction->expects(self::exactly(6))
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $heartbeatService = new FirmwareGenerationHeartbeatService(
            $repository,
            $transaction,
        );

        $service = new FirmwareGenerationService(
            $repository,
            $contextProvider,
            $generator,
            $librarySourceProvider,
            $storage,
            $heartbeatService,
            $transaction,
            $platformLookup,
        );

        $result = $service->generate(
            $firmware->getId(),
            $configuration,
        );

        self::assertSame($firmware, $result);
        self::assertSame(FirmwareStatus::GENERATED, $firmware->getStatus());
        self::assertCount(1, $firmware->getSourceFiles());
        self::assertNotNull($firmware->getManifestChecksum());
    }

    /**
     * @throws \Throwable
     */
    public function testItRejectsGenerationWhenThePlatformIsNotRegistered(): void
    {
        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Unregistered platform test',
            new FirmwareVersion('1.0.0'),
        );

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'unknown-platform',
            'unknown-board',
            'esp-idf',
            'esp-idf',
            [],
        );

        $repository = $this->createMock(FirmwareRepositoryInterface::class);
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $generator = $this->createMock(FirmwareSourceGeneratorInterface::class);
        $librarySourceProvider = $this->createMock(FirmwareLibrarySourceProviderInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);

        $repository->expects(self::once())
            ->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $platformLookup->expects(self::once())
            ->method('exists')
            ->with('unknown-platform')
            ->willReturn(false);

        $repository->expects(self::never())->method('findByIdForUpdate');
        $repository->expects(self::never())->method('save');

        $contextProvider->expects(self::never())->method('createSnapshot');
        $generator->expects(self::never())->method('generate');
        $librarySourceProvider->expects(self::never())->method('provide');

        $storage->expects(self::never())->method('acquireWorkerLock');
        $storage->expects(self::never())->method('store');
        $storage->expects(self::never())->method('releaseWorkerLock');

        $heartbeatService = new FirmwareGenerationHeartbeatService(
            $repository,
            $transaction,
        );

        $service = new FirmwareGenerationService(
            $repository,
            $contextProvider,
            $generator,
            $librarySourceProvider,
            $storage,
            $heartbeatService,
            $transaction,
            $platformLookup,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'Cannot generate firmware: platform "unknown-platform" is not registered in PlatformCatalog.',
        );

        $service->generate($firmware->getId(), $configuration);
    }
}
