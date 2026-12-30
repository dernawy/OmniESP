<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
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
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareDeletionServiceTest extends TestCase
{
    public function testItSoftDeletesFirmwareAndCleansItsStoredFiles(): void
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
        $firmwares->method('findById')->with($firmware->getId())->willReturn($firmware);
        $firmwares->method('findByIdForUpdate')->with($firmware->getId())->willReturn($firmware);
        $firmwares->expects(self::once())->method('save')->with($firmware);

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

        $integrityAssessment = new FirmwareIntegrityAssessmentService(
            $attempts,
            $revisions,
        );

        $archiveStorage = $this->createMock(FirmwareBinaryArchiveStorageInterface::class);
        $archiveStorage->expects(self::never())->method('hasArchive');
        $archiveStorage->expects(self::never())->method('store');

        $binaryArchive = new FirmwareBinaryArchiveService(
            $buildJobs,
            $buildStorage,
            $archiveStorage,
        );

        $service = new FirmwareDeletionService(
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

        $result = $service->delete($projectId, $firmware->getId());

        self::assertInstanceOf(FirmwareDeletionResult::class, $result);
        self::assertSame($firmware, $result->firmware);
        self::assertFalse($result->wasCorrupted);
        self::assertFalse($result->binaryArchiveCreated);
        self::assertSame([], $result->buildJobIds);
        self::assertTrue($firmware->isDeleted());
    }
}
