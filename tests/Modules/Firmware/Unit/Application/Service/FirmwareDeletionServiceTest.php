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
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\Service\FirmwareDeletionService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareDeletionServiceTest extends TestCase
{
    public function testItPreservesTheRecordAndDeletesItsStoredFiles(): void
    {
        $projectId = Uuid::v4()->toRfc4122();
        $deviceId = Uuid::v4()->toRfc4122();
        $firmware = Firmware::create($projectId, $deviceId, 'Test', new FirmwareVersion('1.0.0'));
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->method('findByIdForUpdate')->willReturn($firmware);
        $firmwares->expects(self::once())->method('save')->with($firmware);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $transaction->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation());
        $sources = $this->createMock(FirmwareArtifactStorageInterface::class);
        $sources->expects(self::once())->method('deleteForFirmware')->with($firmware->getId());
        $buildStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $buildJobs = $this->createMock(BuildJobRepositoryInterface::class);
        $buildJobs->method('hasActiveByProjectAndFirmware')->willReturn(false);
        $buildJobs->method('findAllByProjectAndFirmware')->willReturn([]);
        $deployments = $this->createMock(DeploymentJobRepositoryInterface::class);
        $deployments->method('hasActiveByProjectAndFirmware')->willReturn(false);
        $devices = $this->createMock(DeviceRepositoryInterface::class);
        $devices->method('findByIdForUpdate')->willReturn(Device::create($projectId, new DeviceName('Device')));

        $service = new FirmwareDeletionService($firmwares, $transaction, $sources, $buildStorage, $buildJobs, $deployments, $devices);
        $deleted = $service->delete($projectId, $firmware->getId());

        self::assertSame($firmware, $deleted);
        self::assertTrue($firmware->isDeleted());
    }
}
