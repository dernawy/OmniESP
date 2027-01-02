<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareGenerationContextProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareGenerationDispatcherInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\Message\GenerateFirmwareMessage;
use App\Modules\Firmware\Application\Service\FirmwareGenerationSubmissionService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwarePartitionTableConfiguration;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Uid\Uuid;
use Throwable;

final class FirmwareGenerationSubmissionServiceTest extends TestCase
{
    public function testItPersistsAndDispatchesQueuedGeneration(): void
    {
        $firmware = $this->createFirmware();
        $configuration = $this->createConfiguration();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $dispatcher = $this->createMock(FirmwareGenerationDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $contextProvider
            ->method('createSnapshot')
            ->willReturn(
                new FirmwareGenerationSnapshot([
                    'project_id' => 'test-project',
                ]),
            );

        $firmwareRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository
            ->expects(self::once())
            ->method('save')
            ->with($firmware);

        $platformLookup
            ->expects(self::once())
            ->method('exists')
            ->with('esp32')
            ->willReturn(true);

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
                    && $revision->verifyIntegrity(),
            ));

        $attemptRepository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (FirmwareGenerationAttempt $attempt): bool =>
                    $attempt->getFirmwareId() === $firmware->getId()
                    && $attempt->getConfigurationRevisionId() === $firmware->getCurrentConfigurationRevisionId()
                    && $attempt->getStatus()->value === 'QUEUED',
            ));

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(static fn (GenerateFirmwareMessage $message): bool => $message->firmwareId === $firmware->getId() && $message->attemptId === $firmware->getGenerationAttemptId()?->getValue(),));

        $service = new FirmwareGenerationSubmissionService(
            $firmwareRepository,
            $dispatcher,
            $platformLookup,
            $contextProvider,
            $transaction,
            $revisionRepository,
            $attemptRepository,
        );

        $result = $service->submit($firmware->getId(), $configuration);

        self::assertSame($firmware, $result);
        self::assertSame(FirmwareStatus::QUEUED, $result->getStatus());
        self::assertNull($result->getGenerationProgress());
        self::assertNotNull($result->getCurrentConfigurationRevisionId());
        self::assertNotNull($result->getGenerationAttemptId());
    }

    public function testItPersistsTheExactPartitionConfigurationInTheGenerationAttemptSnapshot(): void
    {
        $firmware = $this->createFirmware();

        $csvContent = "# Name, Type, SubType, Offset, Size, Flags\n"
            . "nvs, data, nvs, 0x9000, 0x5000,\n"
            . "app0, app, factory, 0x10000, 0x300000,\n";

        $partitionConfiguration = FirmwarePartitionTableConfiguration::customCsv(
            $csvContent,
            'custom-partitions.csv',
        );

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
            'platformio',
            'arduino',
            [
                'platform_version' => '7.1.2',
                'board' => 'esp32s3-devkitc-1',
                'board_mcu' => 'esp32s3',
                'flash_capacity_mb' => 16,
                'flash_mode' => 'dio',
                'flash_frequency' => '40000000L',
                'monitor_speed' => 115200,
                'maximum_application_partition_bytes' => 3145728,
            ],
            $partitionConfiguration,
            ['core_debug_verbose'],
            [
                [
                    'name' => 'APP_FEATURE',
                    'has_value' => true,
                    'value' => '1',
                ],
            ],
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $dispatcher = $this->createMock(FirmwareGenerationDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $contextProvider
            ->expects(self::once())
            ->method('createSnapshot')
            ->with($firmware->getProjectId(), $firmware->getDeviceId())
            ->willReturn(
                new FirmwareGenerationSnapshot([
                    'project_id' => $firmware->getProjectId(),
                    'device_id' => $firmware->getDeviceId(),
                ]),
            );

        $firmwareRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository
            ->expects(self::once())
            ->method('save')
            ->with($firmware);

        $platformLookup
            ->expects(self::once())
            ->method('exists')
            ->with('esp32')
            ->willReturn(true);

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
                    && $revision->verifyIntegrity()
                    && $revision->getConfiguration()->toArray() === $configuration->toArray(),
            ));

        $savedAttempt = null;

        $attemptRepository
            ->expects(self::once())
            ->method('save')
            ->willReturnCallback(
                static function (FirmwareGenerationAttempt $attempt) use (&$savedAttempt): void {
                    $savedAttempt = $attempt;
                },
            );

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(
                static fn (GenerateFirmwareMessage $message): bool =>
                    $message->firmwareId === $firmware->getId()
                    && $message->attemptId === $firmware->getGenerationAttemptId()?->getValue(),
            ));

        $service = new FirmwareGenerationSubmissionService(
            $firmwareRepository,
            $dispatcher,
            $platformLookup,
            $contextProvider,
            $transaction,
            $revisionRepository,
            $attemptRepository,
        );

        $service->submit($firmware->getId(), $configuration);

        self::assertInstanceOf(FirmwareGenerationAttempt::class, $savedAttempt);

        $snapshot = $savedAttempt->getSnapshot();
        $snapshotData = $snapshot->toArray();

        self::assertSame(
            $firmware->getProjectId(),
            $snapshotData['project_id'],
        );

        self::assertSame(
            $firmware->getDeviceId(),
            $snapshotData['device_id'],
        );

        self::assertArrayHasKey('generation_configuration', $snapshotData);

        $canonicalConfiguration = (new FirmwareGenerationSnapshot([
            'generation_configuration' => $configuration->toArray(),
        ]))->toArray()['generation_configuration'];

        self::assertSame(
            $canonicalConfiguration,
            $snapshotData['generation_configuration'],
        );

        self::assertSame(
            '7.1.2',
            $snapshotData['generation_configuration']['options']['platform_version'],
        );

        self::assertSame(
            'esp32s3-devkitc-1',
            $snapshotData['generation_configuration']['options']['board'],
        );

        self::assertSame(
            16,
            $snapshotData['generation_configuration']['options']['flash_capacity_mb'],
        );

        self::assertSame(
            115200,
            $snapshotData['generation_configuration']['options']['monitor_speed'],
        );

        self::assertSame(
            ['core_debug_verbose'],
            $snapshotData['generation_configuration']['build_flags'],
        );

        self::assertSame(
            [
                [
                    'has_value' => true,
                    'name' => 'APP_FEATURE',
                    'value' => '1',
                ],
            ],
            $snapshotData['generation_configuration']['custom_build_flags'],
        );

        self::assertSame(
            $firmware->getCurrentConfigurationRevisionId(),
            $savedAttempt->getConfigurationRevisionId(),
        );

        $canonicalPartitionTable = (new FirmwareGenerationSnapshot([
            'partition_table' => $partitionConfiguration->toArray(),
        ]))->toArray()['partition_table'];

        self::assertSame(
            $canonicalPartitionTable,
            $snapshotData['generation_configuration']['partition_table'],
        );

        self::assertSame(
            $csvContent,
            $snapshotData['generation_configuration']['partition_table']['content'],
        );

        self::assertSame(
            hash('sha256', $csvContent),
            $snapshotData['generation_configuration']['partition_table']['sha256'],
        );

        self::assertSame(
            $snapshot->getChecksum(),
            $savedAttempt->getSnapshotChecksum(),
        );

        self::assertSame(
            $snapshot->getChecksum(),
            $firmware->getGenerationSnapshotChecksum(),
        );

        self::assertSame(
            $snapshot->getChecksum(),
            $savedAttempt->getSnapshot()->getChecksum(),
        );

        self::assertSame(
            $snapshot->getChecksum(),
            $firmware->getGenerationSnapshot()?->getChecksum(),
        );

        $expectedSnapshot = new FirmwareGenerationSnapshot([
            'project_id' => $firmware->getProjectId(),
            'device_id' => $firmware->getDeviceId(),
            'generation_configuration' => $configuration->toArray(),
        ]);

        self::assertSame(
            $expectedSnapshot->getChecksum(),
            $snapshot->getChecksum(),
        );

        $changedCsv = str_replace(
            '0x300000',
            '0x2F0000',
            $csvContent,
        );

        $changedPartition = FirmwarePartitionTableConfiguration::customCsv(
            $changedCsv,
            'custom-partitions.csv',
        );
    }

    public function testItCreatesANewImmutableRevisionWhenSubmittedConfigurationDiffersFromSelectedRevision(): void
    {
        $firmware = $this->createFirmware();

        $previousConfiguration = $this->createConfiguration();

        $previousRevision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $previousConfiguration,
        );

        $firmware->applyConfigurationRevision($previousRevision);

        $previousChecksum = $previousRevision->getChecksum();

        $newConfiguration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'platformio',
            'arduino',
            [
                'platform_version' => '7.1.2',
                'board' => 'esp32dev',
                'flash_capacity_mb' => 16,
                'flash_mode' => 'dio',
                'flash_frequency' => '40000000L',
                'monitor_speed' => 115200,
            ],
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $dispatcher = $this->createMock(FirmwareGenerationDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $contextProvider
            ->expects(self::once())
            ->method('createSnapshot')
            ->with($firmware->getProjectId(), $firmware->getDeviceId())
            ->willReturn(
                new FirmwareGenerationSnapshot([
                    'project_id' => $firmware->getProjectId(),
                    'device_id' => $firmware->getDeviceId(),
                ]),
            );

        $firmwareRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository
            ->expects(self::once())
            ->method('save')
            ->with($firmware);

        $platformLookup
            ->expects(self::once())
            ->method('exists')
            ->with('esp32')
            ->willReturn(true);

        $revisionRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($previousRevision->getId())
            ->willReturn($previousRevision);

        $revisionRepository
            ->expects(self::once())
            ->method('nextRevisionNumber')
            ->with($firmware->getId())
            ->willReturn(2);

        $createdRevision = null;

        $revisionRepository
            ->expects(self::once())
            ->method('save')
            ->willReturnCallback(
                static function (FirmwareConfigurationRevision $revision) use (&$createdRevision): void {
                    $createdRevision = $revision;
                },
            );

        $createdAttempt = null;

        $attemptRepository
            ->expects(self::once())
            ->method('save')
            ->willReturnCallback(
                static function (FirmwareGenerationAttempt $attempt) use (&$createdAttempt): void {
                    $createdAttempt = $attempt;
                },
            );

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(
                static fn (GenerateFirmwareMessage $message): bool =>
                    $message->firmwareId === $firmware->getId(),
            ));

        $service = new FirmwareGenerationSubmissionService(
            $firmwareRepository,
            $dispatcher,
            $platformLookup,
            $contextProvider,
            $transaction,
            $revisionRepository,
            $attemptRepository,
        );

        $result = $service->submit(
            $firmware->getId(),
            $newConfiguration,
        );

        self::assertSame($firmware, $result);
        self::assertSame(FirmwareStatus::QUEUED, $result->getStatus());

        self::assertInstanceOf(FirmwareConfigurationRevision::class, $createdRevision);
        self::assertInstanceOf(FirmwareGenerationAttempt::class, $createdAttempt);

        // The previous immutable revision must remain unchanged.
        self::assertSame(1, $previousRevision->getRevisionNumber());
        self::assertSame($previousChecksum, $previousRevision->getChecksum());
        self::assertSame(
            $previousConfiguration->toArray(),
            $previousRevision->getConfiguration()->toArray(),
        );

        // A new revision must contain the submitted configuration.
        self::assertSame(2, $createdRevision->getRevisionNumber());
        self::assertNotSame($previousRevision->getId(), $createdRevision->getId());
        self::assertTrue($createdRevision->verifyIntegrity());
        self::assertNotSame($previousChecksum, $createdRevision->getChecksum());

        self::assertSame(
            $newConfiguration->toArray(),
            $createdRevision->getConfiguration()->toArray(),
        );

        // The firmware must select the newly created revision.
        self::assertSame(
            $createdRevision->getId(),
            $result->getCurrentConfigurationRevisionId(),
        );

        // The generation attempt must reference that exact revision.
        self::assertSame(
            $createdRevision->getId(),
            $createdAttempt->getConfigurationRevisionId(),
        );

        // The immutable attempt snapshot must contain the exact submitted configuration.
        $snapshot = $createdAttempt->getSnapshot()->toArray();

        $expectedConfiguration = (new FirmwareGenerationSnapshot([
            'generation_configuration' => $newConfiguration->toArray(),
        ]))->toArray()['generation_configuration'];

        self::assertSame(
            $expectedConfiguration,
            $snapshot['generation_configuration'],
        );
    }

    public function testItQueuesANewAttemptUsingTheNewRevisionAfterFirmwareIsReopened(): void
    {
        $firmware = $this->createFirmware();
        $oldConfiguration = $this->createConfiguration();

        $oldRevision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $oldConfiguration,
        );

        $firmware->applyConfigurationRevision($oldRevision);

        $oldSnapshot = new FirmwareGenerationSnapshot([
            'project_id' => $firmware->getProjectId(),
            'device_id' => $firmware->getDeviceId(),
        ]);

        $oldAttemptId = FirmwareGenerationAttemptId::generate();

        $firmware->queueGeneration($oldConfiguration, $oldSnapshot, $oldAttemptId);
        $firmware->startGeneration($oldConfiguration, $oldSnapshot, $oldAttemptId);
        $firmware->completeGeneration([
            FirmwareSourceFileMetadata::fromSourceFile(
                new FirmwareSourceFile('platformio.ini', '[env:esp32dev]'),
            ),
        ], $oldAttemptId);

        self::assertSame(FirmwareStatus::GENERATED, $firmware->getStatus());

        $firmware->reopen();

        $newConfiguration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'platformio',
            'arduino',
            ['board' => 'esp32s3-devkitc-1'],
        );

        $newRevision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            2,
            $newConfiguration,
        );

        $firmware->applyConfigurationRevision($newRevision);

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $dispatcher = $this->createMock(FirmwareGenerationDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction->method('transactional')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $platformLookup->expects(self::once())
            ->method('exists')
            ->with('esp32')
            ->willReturn(true);

        $firmwareRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository->expects(self::once())
            ->method('save')
            ->with($firmware);

        $revisionRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($newRevision->getId())
            ->willReturn($newRevision);

        $revisionRepository->expects(self::never())
            ->method('nextRevisionNumber');

        $contextProvider->expects(self::once())
            ->method('createSnapshot')
            ->with($firmware->getProjectId(), $firmware->getDeviceId())
            ->willReturn(new FirmwareGenerationSnapshot([
                'project_id' => $firmware->getProjectId(),
                'device_id' => $firmware->getDeviceId(),
            ]));

        $savedAttempt = null;

        $attemptRepository->expects(self::once())
            ->method('save')
            ->willReturnCallback(
                static function (FirmwareGenerationAttempt $attempt) use (&$savedAttempt): void {
                    $savedAttempt = $attempt;
                },
            );

        $dispatcher->expects(self::once())
            ->method('dispatch')
            ->with(self::callback(
                static fn (GenerateFirmwareMessage $message): bool =>
                    $message->firmwareId === $firmware->getId()
                    && $message->attemptId !== $oldAttemptId->getValue(),
            ));

        $service = new FirmwareGenerationSubmissionService(
            $firmwareRepository,
            $dispatcher,
            $platformLookup,
            $contextProvider,
            $transaction,
            $revisionRepository,
            $attemptRepository,
        );

        $service->submit($firmware->getId(), $newConfiguration);

        self::assertInstanceOf(FirmwareGenerationAttempt::class, $savedAttempt);
        self::assertSame(2, $newRevision->getRevisionNumber());
        self::assertSame($newRevision->getId(), $savedAttempt->getConfigurationRevisionId());
        self::assertNotSame($oldAttemptId->getValue(), $savedAttempt->getId());
        $expectedConfiguration = $newConfiguration->toArray();
        ksort($expectedConfiguration, SORT_STRING);
        self::assertSame($expectedConfiguration, $savedAttempt->getSnapshot()->toArray()['generation_configuration'],);
        self::assertTrue($oldRevision->verifyIntegrity());
        self::assertSame($oldConfiguration->toArray(), $oldRevision->getConfiguration()->toArray());
        self::assertSame(FirmwareStatus::QUEUED, $firmware->getStatus());
    }

    public function testItMarksTheFirmwareFailedWhenDispatchFails(): void
    {
        $firmware = $this->createFirmware();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $dispatcher = $this->createMock(FirmwareGenerationDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $contextProvider
            ->method('createSnapshot')
            ->willReturn(
                new FirmwareGenerationSnapshot([
                    'project_id' => 'test-project',
                ]),
            );

        $firmwareRepository
            ->expects(self::exactly(2))
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository
            ->expects(self::exactly(2))
            ->method('save')
            ->with($firmware);

        $platformLookup
            ->method('exists')
            ->with('esp32')
            ->willReturn(true);

        $revisionRepository
            ->expects(self::once())
            ->method('nextRevisionNumber')
            ->with($firmware->getId())
            ->willReturn(1);

        $revisionRepository
            ->expects(self::once())
            ->method('save')
            ->with(self::isInstanceOf(FirmwareConfigurationRevision::class));

        $savedAttempt = null;

        $attemptRepository
            ->expects(self::exactly(2))
            ->method('save')
            ->willReturnCallback(
                static function (FirmwareGenerationAttempt $attempt) use (&$savedAttempt): void {
                    $savedAttempt = $attempt;
                },
            );

        $attemptRepository
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->willReturnCallback(
                static function (string $attemptId) use (&$savedAttempt): ?FirmwareGenerationAttempt {
                    if ($savedAttempt === null || $savedAttempt->getId() !== $attemptId) {
                        return null;
                    }

                    return $savedAttempt;
                },
            );

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->willThrowException(new RuntimeException('private broker detail'));

        $service = new FirmwareGenerationSubmissionService(
            $firmwareRepository,
            $dispatcher,
            $platformLookup,
            $contextProvider,
            $transaction,
            $revisionRepository,
            $attemptRepository,
        );

        try {
            $service->submit($firmware->getId(), $this->createConfiguration());

            self::fail('Expected queue submission to fail.');
        } catch (DomainException $exception) {
            self::assertSame(
                'The firmware generation job could not be queued. Please try again.',
                $exception->getMessage(),
            );

            self::assertInstanceOf(Throwable::class, $exception->getPrevious());
        }

        self::assertSame(FirmwareStatus::INVALID, $firmware->getStatus());
        self::assertStringNotContainsString(
            'private broker detail',
            (string) $firmware->getGenerationError(),
        );

        self::assertNotNull($savedAttempt);
        self::assertSame('FAILED', $savedAttempt->getStatus()->value);
    }

    private function createFirmware(): Firmware
    {
        return Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Queued firmware',
            new FirmwareVersion('1.0.0'),
        );
    }

    private function createConfiguration(?FirmwarePartitionTableConfiguration $partitionTable = null,): FirmwareGenerationConfiguration {

        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'platformio',
            'arduino',
            [],
            $partitionTable,
        );
    }
}
