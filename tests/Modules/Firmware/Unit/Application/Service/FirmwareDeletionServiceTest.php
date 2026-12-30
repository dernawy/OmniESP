<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use App\Modules\Device\Domain\Entity\Device;
use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\Device\Domain\ValueObject\DeviceName;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareBinaryArchiveStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\DTO\FirmwareDeletionResult;
use App\Modules\Firmware\Application\Service\FirmwareBinaryArchiveService;
use App\Modules\Firmware\Application\Service\FirmwareDeletionService;
use App\Modules\Firmware\Application\Service\FirmwareIntegrityAssessmentService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

final class FirmwareDeletionServiceTest extends TestCase
{
    public function testItSoftDeletesNormalFirmwareWithoutCreatingBinaryArchive(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $deviceId = Uuid::v4()->toRfc4122();
        $firmware = Firmware::create(
            $projectId,
            $deviceId,
            'Test',
            new FirmwareVersion('1.0.0'),
        );

        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);
        $firmwares->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);
        $firmwares->expects(self::exactly(2))
            ->method('save')
            ->with($firmware);

        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $transaction->method('transactional')->willReturnCallback(
            static fn (callable $operation): mixed => $operation(),
        );

        $sources = $this->createMock(FirmwareArtifactStorageInterface::class);
        $sources->expects(self::once())
            ->method('deleteForFirmware')
            ->with($firmware->getId());

        $buildStorage = $this->createMock(BuildArtifactStorageInterface::class);

        $buildJobs = $this->createMock(BuildJobRepositoryInterface::class);
        $buildJobs->method('hasActiveByProjectAndFirmware')->willReturn(false);
        $buildJobs->method('countByProjectAndFirmware')->willReturn(0);
        $buildJobs->method('findAllByProjectAndFirmware')->willReturn([]);

        $deployments = $this->createMock(DeploymentJobRepositoryInterface::class);
        $deployments->method('hasActiveByProjectAndFirmware')->willReturn(false);

        $devices = $this->createMock(DeviceRepositoryInterface::class);
        $devices->method('findByIdForUpdate')->willReturn(
            Device::create($projectId, new DeviceName('Device')),
        );

        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $attempts->method('hasActiveForFirmware')->willReturn(false);

        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $archiveStorage = $this->createMock(FirmwareBinaryArchiveStorageInterface::class);
        $archiveStorage->expects(self::never())->method('hasArchive');
        $archiveStorage->expects(self::never())->method('store');
        $archiveStorage->expects(self::never())->method('matches');

        $service = $this->createDeletionService(
            $firmwares,
            $transaction,
            $sources,
            $buildStorage,
            $buildJobs,
            $deployments,
            $devices,
            $attempts,
            $revisions,
            $archiveStorage,
        );

        $result = $service->delete($projectId, $firmware->getId());

        self::assertInstanceOf(FirmwareDeletionResult::class, $result);
        self::assertSame($firmware, $result->firmware);
        self::assertFalse($result->wasCorrupted);
        self::assertFalse($result->binaryArchiveCreated);
        self::assertSame([], $result->buildJobIds);
        self::assertTrue($firmware->isDeleted());
        self::assertTrue($firmware->isDeletionCleanupCompleted());
    }

    public function testItPreservesVerifiedBinaryArchiveBeforeCleaningCorruptedFirmwareArtifacts(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $deviceId = Uuid::v4()->toRfc4122();

        $firmware = Firmware::create(
            $projectId,
            $deviceId,
            'Corrupted firmware',
            new FirmwareVersion('1.0.0'),
        );

        $attemptId = $this->markFirmwareAsCorrupted($firmware);

        $contents = 'verified-firmware-binary';
        $job = $this->createSuccessfulBuildJob($firmware, $contents);
        $events = [];

        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);
        $firmwares->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwares->expects(self::exactly(2))
            ->method('save')
            ->with($firmware)
            ->willReturnCallback(
                static function (Firmware $saved) use (&$events): void {
                    $events[] = $saved->isDeletionCleanupCompleted()
                        ? 'cleanup_complete'
                        : 'soft_delete';
                },
            );

        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $transaction->method('transactional')->willReturnCallback(
            static fn (callable $operation): mixed => $operation(),
        );

        $sources = $this->createMock(FirmwareArtifactStorageInterface::class);
        $sources->expects(self::exactly(2))
            ->method('acquireWorkerLock')
            ->with($firmware->getId(), $attemptId)
            ->willReturn(true);
        $sources->expects(self::exactly(2))
            ->method('releaseWorkerLock')
            ->with($firmware->getId(), $attemptId);
        $sources->expects(self::once())
            ->method('deleteForFirmware')
            ->with($firmware->getId());

        $buildStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $buildStorage->expects(self::once())
            ->method('listBinaryFiles')
            ->with($job->getId())
            ->willReturn([$job->getId() . '/firmware.bin']);

        $buildStorage->expects(self::exactly(4))
            ->method('read')
            ->willReturnCallback(
                static fn (BuildArtifact $artifact): ?string =>
                $artifact->fileName === 'firmware.bin'
                    ? $contents
                    : null,
            );

        $buildStorage->expects(self::once())
            ->method('deleteForBuild')
            ->with($job->getId())
            ->willReturnCallback(
                static function () use (&$events): void {
                    $events[] = 'build_cleanup';
                },
            );

        $buildJobs = $this->createMock(BuildJobRepositoryInterface::class);
        $buildJobs->method('hasActiveByProjectAndFirmware')->willReturn(false);
        $buildJobs->method('countByProjectAndFirmware')->willReturn(1);
        $buildJobs->method('findAllByProjectAndFirmware')->willReturn([$job]);

        $deployments = $this->createMock(DeploymentJobRepositoryInterface::class);
        $deployments->method('hasActiveByProjectAndFirmware')->willReturn(false);

        $devices = $this->createMock(DeviceRepositoryInterface::class);
        $devices->method('findByIdForUpdate')->willReturn(
            Device::create($projectId, new DeviceName('Device')),
        );

        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $attempts->method('hasActiveForFirmware')->willReturn(false);

        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $archiveStorage = $this->createMock(FirmwareBinaryArchiveStorageInterface::class);

        $archiveChecks = 0;
        $archiveStorage->expects(self::exactly(2))
            ->method('hasArchive')
            ->with($firmware->getId())
            ->willReturnCallback(
                static function () use (&$archiveChecks): bool {
                    ++$archiveChecks;

                    return $archiveChecks === 2;
                },
            );

        $archiveStorage->expects(self::once())
            ->method('store')
            ->with(
                $firmware->getId(),
                self::isInstanceOf(\Generator::class),
            )
            ->willReturnCallback(
                static function (string $firmwareId, iterable $artifacts) use (&$events): void {
                    $entries = iterator_to_array($artifacts, false);

                    self::assertCount(1, $entries);
                    self::assertSame('firmware.bin', $entries[0]['fileName']);
                    self::assertTrue($entries[0]['latestSuccessful']);

                    $events[] = 'archive_store';
                },
            );

        $archiveStorage->expects(self::once())
            ->method('matches')
            ->with(
                $firmware->getId(),
                self::isInstanceOf(\Generator::class),
            )
            ->willReturnCallback(
                static function (string $firmwareId, iterable $artifacts): bool {
                    $entries = iterator_to_array($artifacts, false);

                    return count($entries) === 1
                        && $entries[0]['fileName'] === 'firmware.bin'
                        && hash_equals(
                            $entries[0]['sha256'],
                            hash('sha256', $entries[0]['contents']),
                        );
                },
            );

        $service = $this->createDeletionService(
            $firmwares,
            $transaction,
            $sources,
            $buildStorage,
            $buildJobs,
            $deployments,
            $devices,
            $attempts,
            $revisions,
            $archiveStorage,
        );

        $result = $service->delete($projectId, $firmware->getId());

        self::assertTrue($result->wasCorrupted);
        self::assertTrue($result->binaryArchiveCreated);
        self::assertSame([$job->getId()], $result->buildJobIds);
        self::assertTrue($firmware->isDeleted());
        self::assertTrue($firmware->isDeletionCleanupCompleted());

        self::assertSame(
            [
                'archive_store',
                'soft_delete',
                'build_cleanup',
                'cleanup_complete',
            ],
            $events,
        );
    }

    public function testItAbortsCorruptedFirmwareDeletionWhenPhysicalBinaryInventoryDoesNotMatchMetadata(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $deviceId = Uuid::v4()->toRfc4122();

        $firmware = Firmware::create(
            $projectId,
            $deviceId,
            'Corrupted firmware',
            new FirmwareVersion('1.0.0'),
        );

        $attemptId = $this->markFirmwareAsCorrupted($firmware);

        $job = $this->createSuccessfulBuildJob($firmware, 'firmware-binary');

        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);
        $firmwares->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);
        $firmwares->expects(self::never())->method('save');

        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $transaction->method('transactional')->willReturnCallback(
            static fn (callable $operation): mixed => $operation(),
        );

        $sources = $this->createMock(FirmwareArtifactStorageInterface::class);
        $sources->expects(self::once())
            ->method('acquireWorkerLock')
            ->with($firmware->getId(), $attemptId)
            ->willReturn(true);
        $sources->expects(self::once())
            ->method('releaseWorkerLock')
            ->with($firmware->getId(), $attemptId);
        $sources->expects(self::never())->method('deleteForFirmware');

        $buildStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $buildStorage->expects(self::once())
            ->method('listBinaryFiles')
            ->with($job->getId())
            ->willReturn([]);
        $buildStorage->expects(self::never())->method('read');
        $buildStorage->expects(self::never())->method('deleteForBuild');

        $buildJobs = $this->createMock(BuildJobRepositoryInterface::class);
        $buildJobs->method('hasActiveByProjectAndFirmware')->willReturn(false);
        $buildJobs->method('countByProjectAndFirmware')->willReturn(1);
        $buildJobs->method('findAllByProjectAndFirmware')->willReturn([$job]);

        $deployments = $this->createMock(DeploymentJobRepositoryInterface::class);
        $deployments->method('hasActiveByProjectAndFirmware')->willReturn(false);

        $devices = $this->createMock(DeviceRepositoryInterface::class);
        $devices->method('findByIdForUpdate')->willReturn(
            Device::create($projectId, new DeviceName('Device')),
        );

        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $attempts->method('hasActiveForFirmware')->willReturn(false);

        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $archiveStorage = $this->createMock(FirmwareBinaryArchiveStorageInterface::class);
        $archiveStorage->expects(self::once())
            ->method('hasArchive')
            ->with($firmware->getId())
            ->willReturn(false);
        $archiveStorage->expects(self::never())->method('store');
        $archiveStorage->expects(self::never())->method('matches');

        $service = $this->createDeletionService(
            $firmwares,
            $transaction,
            $sources,
            $buildStorage,
            $buildJobs,
            $deployments,
            $devices,
            $attempts,
            $revisions,
            $archiveStorage,
        );

        try {
            $service->delete($projectId, $firmware->getId());

            self::fail(
                'Deletion should stop when physical binary inventory does not match recorded metadata.',
            );
        } catch (RuntimeException $exception) {
            self::assertStringContainsString(
                'do not match their recorded artifact metadata',
                $exception->getMessage(),
            );
        }

        self::assertFalse($firmware->isDeleted());
    }

    private function markFirmwareAsCorrupted(Firmware $firmware): string
    {
        $attemptId = FirmwareGenerationAttemptId::generate();

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32dev',
            'platformio',
            'arduino',
        );

        $snapshot = new FirmwareGenerationSnapshot([
            'test_fixture' => 'generation-history-without-configuration-revision',
        ]);

        $firmware->queueGeneration(
            $configuration,
            $snapshot,
            $attemptId,
        );

        $firmware->failQueuedGeneration(
            'Test fixture: generation was rejected before a configuration revision was persisted.',
        );

        return $attemptId->getValue();
    }

    private function createDeletionService(
        FirmwareRepositoryInterface $firmwares,
        FirmwareTransactionInterface $transaction,
        FirmwareArtifactStorageInterface $sources,
        BuildArtifactStorageInterface $buildStorage,
        BuildJobRepositoryInterface $buildJobs,
        DeploymentJobRepositoryInterface $deployments,
        DeviceRepositoryInterface $devices,
        FirmwareGenerationAttemptRepositoryInterface $attempts,
        FirmwareConfigurationRevisionRepositoryInterface $revisions,
        FirmwareBinaryArchiveStorageInterface $archiveStorage,
    ): FirmwareDeletionService {
        $integrityAssessment = new FirmwareIntegrityAssessmentService(
            $attempts,
            $revisions,
            $buildJobs,
        );

        $binaryArchive = new FirmwareBinaryArchiveService(
            $buildJobs,
            $buildStorage,
            $archiveStorage,
        );

        return new FirmwareDeletionService(
            $firmwares,
            $transaction,
            $sources,
            $buildStorage,
            $buildJobs,
            $deployments,
            $devices,
            $attempts,
            $integrityAssessment,
            $binaryArchive,
        );
    }

    private function createSuccessfulBuildJob(
        Firmware $firmware,
        string $contents,
    ): BuildJob {
        $job = BuildJob::create(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
        );

        $artifact = new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            'firmware.bin',
            $job->getId() . '/firmware.bin',
            'application/octet-stream',
            strlen($contents),
            hash('sha256', $contents),
        );

        $job->start();
        $job->succeed(
            BuildResult::success(
                100,
                artifacts: [$artifact],
            ),
        );

        return $job;
    }
}
