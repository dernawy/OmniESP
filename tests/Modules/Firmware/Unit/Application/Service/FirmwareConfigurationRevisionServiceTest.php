<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\Service\FirmwareConfigurationRevisionService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use DomainException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareConfigurationRevisionServiceTest extends TestCase
{
    public function testItCreatesAndAppliesANewConfigurationRevision(): void
    {
        $firmware = $this->createFirmware();
        $configuration = $this->createConfiguration();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->expects(self::once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $firmwareRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $revisionRepository
            ->expects(self::once())
            ->method('nextRevisionNumber')
            ->with($firmware->getId())
            ->willReturn(1);

        $revisionRepository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (FirmwareConfigurationRevision $revision): bool =>
                    $revision->getFirmwareId() === $firmware->getId()
                    && $revision->getRevisionNumber() === 1
                    && $revision->getConfiguration()->toArray() === $configuration->toArray()
            ));

        $firmwareRepository
            ->expects(self::once())
            ->method('save')
            ->with($firmware);

        $service = new FirmwareConfigurationRevisionService(
            $firmwareRepository,
            $revisionRepository,
            $transaction,
        );

        $revision = $service->saveConfiguration(
            $firmware->getId(),
            $configuration,
        );

        self::assertSame($firmware->getId(), $revision->getFirmwareId());
        self::assertSame(1, $revision->getRevisionNumber());
        self::assertTrue($revision->verifyIntegrity());
        self::assertSame($revision->getId(), $firmware->getCurrentConfigurationRevisionId());
    }

    public function testItPreservesPartitionConfigurationAndIncludesItInRevisionIntegrity(): void
    {
        $firmware = $this->createFirmware();

        $firstCsv = "nvs,data,nvs,0x9000,0x5000,\n"
            . "app0,app,factory,0x10000,0x300000,\n";

        $secondCsv = "nvs,data,nvs,0x9000,0x5000,\n"
            . "app0,app,factory,0x10000,0x2F0000,\n";

        $firstPartition = FirmwarePartitionTableConfiguration::customCsv(
            $firstCsv,
            'custom-partitions.csv',
        );

        $secondPartition = FirmwarePartitionTableConfiguration::customCsv(
            $secondCsv,
            'custom-partitions.csv',
        );

        $firstConfiguration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'platformio',
            'arduino',
            ['board' => 'esp32dev'],
            $firstPartition,
        );

        $secondConfiguration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'platformio',
            'arduino',
            ['board' => 'esp32dev'],
            $secondPartition,
        );

        $firstRevision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $firstConfiguration,
        );

        $secondRevision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            2,
            $secondConfiguration,
        );

        self::assertTrue($firstRevision->verifyIntegrity());
        self::assertTrue($secondRevision->verifyIntegrity());

        self::assertSame(
            $firstConfiguration->toArray(),
            $firstRevision->getConfiguration()->toArray(),
        );

        self::assertSame(
            $firstPartition->toArray(),
            $firstRevision->getConfiguration()->partitionTable?->toArray(),
        );

        self::assertNotSame(
            $firstRevision->getChecksum(),
            $secondRevision->getChecksum(),
            'Changing the partition CSV must change the immutable revision checksum.',
        );
    }

    public function testItAppliesAnExistingRevisionWithoutCreatingANewOne(): void
    {
        $firmware = $this->createFirmware();

        $revision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $this->createConfiguration(),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->expects(self::once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $firmwareRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $revisionRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($revision->getId())
            ->willReturn($revision);

        $revisionRepository
            ->expects(self::never())
            ->method('save');

        $firmwareRepository
            ->expects(self::once())
            ->method('save')
            ->with($firmware);

        $service = new FirmwareConfigurationRevisionService(
            $firmwareRepository,
            $revisionRepository,
            $transaction,
        );

        $result = $service->applyRevision(
            $firmware->getId(),
            $revision->getId(),
        );

        self::assertSame($revision, $result);
        self::assertSame($revision->getId(), $firmware->getCurrentConfigurationRevisionId());
    }

    public function testItRejectsARevisionBelongingToAnotherFirmware(): void
    {
        $firmware = $this->createFirmware();

        $revision = FirmwareConfigurationRevision::create(
            Uuid::v4()->toRfc4122(),
            1,
            $this->createConfiguration(),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->expects(self::once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $firmwareRepository
            ->method('findByIdForUpdate')
            ->willReturn($firmware);

        $revisionRepository
            ->method('findByIdForUpdate')
            ->with($revision->getId())
            ->willReturn($revision);

        $firmwareRepository
            ->expects(self::never())
            ->method('save');

        $service = new FirmwareConfigurationRevisionService(
            $firmwareRepository,
            $revisionRepository,
            $transaction,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The requested configuration revision does not belong to this firmware.'
        );

        $service->applyRevision($firmware->getId(), $revision->getId());
    }

    public function testItRejectsAnUnknownFirmware(): void
    {
        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->expects(self::once())
            ->method('transactional')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $firmwareRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->willReturn(null);

        $revisionRepository
            ->expects(self::never())
            ->method('nextRevisionNumber');

        $service = new FirmwareConfigurationRevisionService(
            $firmwareRepository,
            $revisionRepository,
            $transaction,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessageMatches('/was not found/');

        $service->saveConfiguration(
            Uuid::v4()->toRfc4122(),
            $this->createConfiguration(),
        );
    }

    public function testItRejectsConfigurationChangesWhileGenerationIsActive(): void
    {
        $firmware = $this->createFirmware();

        $firmware->startGeneration(
            $this->createConfiguration(),
            new FirmwareGenerationSnapshot([
                'project_id' => Uuid::v4()->toRfc4122(),
                'features' => [],
            ]),
            FirmwareGenerationAttemptId::generate(),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->method('transactional')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $firmwareRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $revisionRepository
            ->expects(self::never())
            ->method('nextRevisionNumber');

        $revisionRepository
            ->expects(self::never())
            ->method('save');

        $firmwareRepository
            ->expects(self::never())
            ->method('save');

        $service = new FirmwareConfigurationRevisionService(
            $firmwareRepository,
            $revisionRepository,
            $transaction,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Firmware cannot be modified in its current status.');

        $service->saveConfiguration(
            $firmware->getId(),
            $this->createConfiguration(),
        );
    }

    public function testItCreatesNewRevisionWithoutChangingPreviouslySavedRevisions(): void
    {
        $firmware = $this->createFirmware();

        $firstConfiguration = $this->createConfiguration();

        $secondConfiguration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'platformio',
            'arduino',
            ['board' => 'esp32s3-devkitc-1'],
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->expects(self::exactly(2))
            ->method('transactional')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $firmwareRepository
            ->expects(self::exactly(2))
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository
            ->expects(self::exactly(2))
            ->method('save')
            ->with($firmware);

        $revisionRepository
            ->expects(self::exactly(2))
            ->method('nextRevisionNumber')
            ->with($firmware->getId())
            ->willReturnOnConsecutiveCalls(1, 2);

        $savedRevisions = [];

        $revisionRepository
            ->expects(self::exactly(2))
            ->method('save')
            ->willReturnCallback(
                static function (FirmwareConfigurationRevision $revision) use (&$savedRevisions): void {
                    $savedRevisions[] = $revision;
                },
            );

        $service = new FirmwareConfigurationRevisionService(
            $firmwareRepository,
            $revisionRepository,
            $transaction,
        );

        $firstRevision = $service->saveConfiguration(
            $firmware->getId(),
            $firstConfiguration,
        );

        $secondRevision = $service->saveConfiguration(
            $firmware->getId(),
            $secondConfiguration,
        );

        self::assertCount(2, $savedRevisions);

        self::assertSame(1, $firstRevision->getRevisionNumber());
        self::assertSame(2, $secondRevision->getRevisionNumber());

        self::assertSame($firstConfiguration->toArray(), $firstRevision->getConfiguration()->toArray());
        self::assertSame($secondConfiguration->toArray(), $secondRevision->getConfiguration()->toArray());

        self::assertNotSame($firstRevision->getId(), $secondRevision->getId());
        self::assertNotSame($firstRevision->getChecksum(), $secondRevision->getChecksum());

        self::assertTrue($firstRevision->verifyIntegrity());
        self::assertTrue($secondRevision->verifyIntegrity());

        self::assertSame($firstRevision, $savedRevisions[0]);
        self::assertSame($secondRevision, $savedRevisions[1]);

        self::assertSame(
            $secondRevision->getId(),
            $firmware->getCurrentConfigurationRevisionId(),
        );
    }

    public function testItRejectsConfigurationChangesWhileGenerationIsQueued(): void
    {
        $firmware = $this->createFirmware();

        $firmware->queueGeneration(
            $this->createConfiguration(),
            new FirmwareGenerationSnapshot([
                'project_id' => Uuid::v4()->toRfc4122(),
                'features' => [],
            ]),
            FirmwareGenerationAttemptId::generate(),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->method('transactional')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $firmwareRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $revisionRepository
            ->expects(self::never())
            ->method('nextRevisionNumber');

        $revisionRepository
            ->expects(self::never())
            ->method('save');

        $firmwareRepository
            ->expects(self::never())
            ->method('save');

        $service = new FirmwareConfigurationRevisionService(
            $firmwareRepository,
            $revisionRepository,
            $transaction,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Firmware cannot be modified in its current status.');

        $service->saveConfiguration(
            $firmware->getId(),
            $this->createConfiguration(),
        );
    }

    public function testItRejectsApplyingARevisionWhoseChecksumWasModified(): void
    {
        $firmware = $this->createFirmware();

        $revision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $this->createConfiguration(),
        );

        $checksumProperty = new \ReflectionProperty(
            FirmwareConfigurationRevision::class,
            'checksum',
        );

        $checksumProperty->setValue($revision, str_repeat('0', 64));

        self::assertFalse($revision->verifyIntegrity());

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->method('transactional')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $firmwareRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $revisionRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($revision->getId())
            ->willReturn($revision);

        $firmwareRepository
            ->expects(self::never())
            ->method('save');

        $service = new FirmwareConfigurationRevisionService(
            $firmwareRepository,
            $revisionRepository,
            $transaction,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The requested firmware configuration revision failed its integrity check.',
        );

        $service->applyRevision(
            $firmware->getId(),
            $revision->getId(),
        );
    }

    private function createFirmware(): Firmware
    {
        return Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Revision test firmware',
            new FirmwareVersion('1.0.0'),
        );
    }

    private function createConfiguration(): FirmwareGenerationConfiguration
    {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'platformio',
            'arduino',
            ['board' => 'esp32dev'],
        );
    }
}
