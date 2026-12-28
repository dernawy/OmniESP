<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\Service\FirmwareLifecycleService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use DomainException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareLifecycleServiceTest extends TestCase
{
    public function testItReopensFirmwareWhenNoBuildOrDeploymentIsActive(): void
    {
        $firmware = $this->createGeneratedFirmware();

        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->expects(self::once())->method('findById')->with($firmware->getId())->willReturn($firmware);
        $firmwares->expects(self::once())->method('findByIdForUpdate')->with($firmware->getId())->willReturn($firmware);
        $firmwares->expects(self::once())->method('save')->with($firmware);

        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $storage->expects(self::once())->method('acquireWorkerLock')->with(
            $firmware->getId(),
            $firmware->getGenerationAttemptId()?->getValue(),
        )->willReturn(true);
        $storage->expects(self::once())->method('delete')->with(
            $firmware->getId(),
            $firmware->getGenerationAttemptId()?->getValue(),
        );
        $storage->expects(self::once())->method('releaseWorkerLock')->with(
            $firmware->getId(),
            $firmware->getGenerationAttemptId()?->getValue(),
        );

        $buildJobs = $this->createMock(BuildJobRepositoryInterface::class);
        $buildJobs->expects(self::once())->method('hasActiveByProjectAndFirmware')->willReturn(false);

        $deploymentJobs = $this->createMock(DeploymentJobRepositoryInterface::class);
        $deploymentJobs->expects(self::once())->method('hasActiveByProjectAndFirmware')->willReturn(false);

        $service = $this->createService($firmwares, $storage, $buildJobs, $deploymentJobs);

        $result = $service->reopen($firmware->getId());

        self::assertSame($firmware, $result);
        self::assertSame(FirmwareStatus::DRAFT, $firmware->getStatus());
        self::assertNull($firmware->getGenerationAttemptId());
    }

    public function testItRejectsReopeningWhileABuildIsActive(): void
    {
        $firmware = $this->createGeneratedFirmware();

        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->method('findById')->willReturn($firmware);
        $firmwares->method('findByIdForUpdate')->willReturn($firmware);
        $firmwares->expects(self::never())->method('save');

        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $storage->method('acquireWorkerLock')->willReturn(true);
        $storage->expects(self::never())->method('delete');
        $storage->expects(self::once())->method('releaseWorkerLock');

        $buildJobs = $this->createMock(BuildJobRepositoryInterface::class);
        $buildJobs->expects(self::once())->method('hasActiveByProjectAndFirmware')->willReturn(true);

        $deploymentJobs = $this->createMock(DeploymentJobRepositoryInterface::class);
        $deploymentJobs->expects(self::never())->method('hasActiveByProjectAndFirmware');

        $service = $this->createService($firmwares, $storage, $buildJobs, $deploymentJobs);

        try {
            $service->reopen($firmware->getId());
            self::fail('Expected reopening to be rejected while a build is active.');
        } catch (DomainException $exception) {
            self::assertStringContainsString('while a build or deployment is active', $exception->getMessage());
        }

        self::assertSame(FirmwareStatus::GENERATED, $firmware->getStatus());
    }

    public function testItRejectsReopeningWhileADeploymentIsActive(): void
    {
        $firmware = $this->createGeneratedFirmware();

        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->method('findById')->willReturn($firmware);
        $firmwares->method('findByIdForUpdate')->willReturn($firmware);
        $firmwares->expects(self::never())->method('save');

        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $storage->method('acquireWorkerLock')->willReturn(true);
        $storage->expects(self::never())->method('delete');
        $storage->expects(self::once())->method('releaseWorkerLock');

        $buildJobs = $this->createMock(BuildJobRepositoryInterface::class);
        $buildJobs->method('hasActiveByProjectAndFirmware')->willReturn(false);

        $deploymentJobs = $this->createMock(DeploymentJobRepositoryInterface::class);
        $deploymentJobs->expects(self::once())->method('hasActiveByProjectAndFirmware')->willReturn(true);

        $service = $this->createService($firmwares, $storage, $buildJobs, $deploymentJobs);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('while a build or deployment is active');

        $service->reopen($firmware->getId());
    }

    public function testItRejectsArchivingWhileABuildIsActive(): void
    {
        $firmware = $this->createGeneratedFirmware();

        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->expects(self::once())->method('findByIdForUpdate')->willReturn($firmware);
        $firmwares->expects(self::never())->method('save');

        $buildJobs = $this->createMock(BuildJobRepositoryInterface::class);
        $buildJobs->expects(self::once())->method('hasActiveByProjectAndFirmware')->willReturn(true);

        $deploymentJobs = $this->createMock(DeploymentJobRepositoryInterface::class);
        $deploymentJobs->expects(self::never())->method('hasActiveByProjectAndFirmware');

        $service = $this->createService(
            $firmwares,
            $this->createMock(FirmwareArtifactStorageInterface::class),
            $buildJobs,
            $deploymentJobs,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('while a build or deployment is active');

        $service->archive($firmware->getId());
    }

    public function testItArchivesFirmwareWhenNoBuildOrDeploymentIsActive(): void
    {
        $firmware = $this->createGeneratedFirmware();

        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $firmwares->expects(self::once())->method('findByIdForUpdate')->willReturn($firmware);
        $firmwares->expects(self::once())->method('save')->with($firmware);

        $buildJobs = $this->createMock(BuildJobRepositoryInterface::class);
        $buildJobs->method('hasActiveByProjectAndFirmware')->willReturn(false);

        $deploymentJobs = $this->createMock(DeploymentJobRepositoryInterface::class);
        $deploymentJobs->method('hasActiveByProjectAndFirmware')->willReturn(false);

        $service = $this->createService(
            $firmwares,
            $this->createMock(FirmwareArtifactStorageInterface::class),
            $buildJobs,
            $deploymentJobs,
        );

        $result = $service->archive($firmware->getId());

        self::assertSame($firmware, $result);
        self::assertSame(FirmwareStatus::ARCHIVED, $firmware->getStatus());
    }

    private function createService(
        FirmwareRepositoryInterface $firmwares,
        FirmwareArtifactStorageInterface $storage,
        BuildJobRepositoryInterface $buildJobs,
        DeploymentJobRepositoryInterface $deploymentJobs,
    ): FirmwareLifecycleService {
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $transaction->method('transactional')->willReturnCallback(
            static fn (callable $operation): mixed => $operation(),
        );

        return new FirmwareLifecycleService(
            $firmwares,
            $storage,
            $transaction,
            $buildJobs,
            $deploymentJobs,
        );
    }

    private function createGeneratedFirmware(): Firmware
    {
        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Lifecycle test firmware',
            new FirmwareVersion('1.0.0'),
        );

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'platformio',
            'arduino',
        );

        $attemptId = FirmwareGenerationAttemptId::generate();

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => Uuid::v4()->toRfc4122(),
            'features' => [],
        ]);

        $firmware->startGeneration($configuration, $snapshot, $attemptId);

        $content = 'void setup() {}';

        $firmware->completeGeneration([
            new FirmwareSourceFileMetadata(
                'src/main.cpp',
                hash('sha256', $content),
                strlen($content),
            ),
        ], $attemptId);

        return $firmware;
    }
}
