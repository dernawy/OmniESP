<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\DTO\FirmwareRecoveryCandidate;
use App\Modules\Firmware\Application\Service\FirmwareGenerationRecoveryService;
use App\Modules\Firmware\Application\Service\FirmwareRecoveryCandidateService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareGenerationRecoveryServiceTest extends TestCase
{
    public function testItRecoversAnExpiredAttemptAndDeletesItsArtifacts(): void
    {
        $firmware = $this->createExpiredGeneratingFirmware();
        $attemptId = $firmware->getGenerationAttemptId();

        self::assertNotNull($attemptId);

        $attempt = $this->createExpiredGeneratingAttempt(
            $firmware->getId(),
            $attemptId,
        );

        $candidate = new FirmwareRecoveryCandidate(
            $firmware->getId(),
            $firmware->getProjectId(),
            $firmware->getDeviceId(),
            $attemptId->getValue(),
            $firmware->getGenerationStartedAt(),
            $firmware->getGenerationHeartbeatAt(),
            $firmware->getGenerationLeaseExpiresAt(),
        );

        $repository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $storage->expects(self::once())
            ->method('acquireWorkerLock')
            ->with($firmware->getId(), $attemptId->getValue())
            ->willReturn(true);

        $repository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $attemptRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($attemptId->getValue())
            ->willReturn($attempt);

        $attemptRepository->expects(self::once())
            ->method('save')
            ->with($attempt);

        $repository->expects(self::once())
            ->method('save')
            ->with($firmware);

        $storage->expects(self::once())
            ->method('delete')
            ->with($firmware->getId(), $attemptId->getValue());

        $storage->expects(self::once())
            ->method('releaseWorkerLock')
            ->with($firmware->getId(), $attemptId->getValue());

        $transaction->expects(self::once())
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $service = new FirmwareGenerationRecoveryService(
            $repository,
            $storage,
            $transaction,
            new FirmwareRecoveryCandidateService($repository),
            $attemptRepository,
        );

        self::assertTrue($service->recover($candidate));
        self::assertSame(FirmwareStatus::INVALID, $firmware->getStatus());
        self::assertSame(FirmwareGenerationAttemptStatus::FAILED, $attempt->getStatus());
        self::assertNotNull($attempt->getFinishedAt());
        self::assertNull($attempt->getLeaseExpiresAt());
    }

    public function testItSkipsRecoveryWhenAnotherWorkerOwnsTheLock(): void
    {
        $attemptId = FirmwareGenerationAttemptId::generate();

        $candidate = new FirmwareRecoveryCandidate(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            $attemptId->getValue(),
            new \DateTimeImmutable('-10 minutes'),
            new \DateTimeImmutable('-5 minutes'),
            new \DateTimeImmutable('-2 minutes'),
        );

        $repository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $storage->expects(self::once())
            ->method('acquireWorkerLock')
            ->willReturn(false);

        $storage->expects(self::never())->method('delete');
        $storage->expects(self::never())->method('releaseWorkerLock');
        $transaction->expects(self::never())->method('transactional');
        $repository->expects(self::never())->method('findByIdForUpdate');
        $attemptRepository->expects(self::never())->method('findByIdForUpdate');

        $service = new FirmwareGenerationRecoveryService(
            $repository,
            $storage,
            $transaction,
            new FirmwareRecoveryCandidateService($repository),
            $attemptRepository,
        );

        self::assertFalse($service->recover($candidate));
    }

    public function testItSkipsRecoveryWhenThePersistedAttemptLeaseHasNotExpired(): void
    {
        $firmware = $this->createExpiredGeneratingFirmware();
        $attemptId = $firmware->getGenerationAttemptId();

        self::assertNotNull($attemptId);

        $attempt = FirmwareGenerationAttempt::create(
            $firmware->getId(),
            Uuid::v4()->toRfc4122(),
            new FirmwareGenerationSnapshot(['project_id' => 'test-project']),
            $attemptId,
        );
        $attempt->start(120);

        $candidate = new FirmwareRecoveryCandidate(
            $firmware->getId(),
            $firmware->getProjectId(),
            $firmware->getDeviceId(),
            $attemptId->getValue(),
            $firmware->getGenerationStartedAt(),
            $firmware->getGenerationHeartbeatAt(),
            $firmware->getGenerationLeaseExpiresAt(),
        );

        $repository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $storage->expects(self::once())->method('acquireWorkerLock')->willReturn(true);
        $storage->expects(self::never())->method('delete');
        $storage->expects(self::once())->method('releaseWorkerLock');

        $repository->expects(self::once())
            ->method('findByIdForUpdate')
            ->willReturn($firmware);

        $repository->expects(self::never())->method('save');

        $attemptRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->willReturn($attempt);

        $attemptRepository->expects(self::never())->method('save');

        $transaction->expects(self::once())
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $service = new FirmwareGenerationRecoveryService(
            $repository,
            $storage,
            $transaction,
            new FirmwareRecoveryCandidateService($repository),
            $attemptRepository,
        );

        self::assertFalse($service->recover($candidate));
        self::assertSame(FirmwareGenerationAttemptStatus::GENERATING, $attempt->getStatus());
    }

    private function createExpiredGeneratingFirmware(): Firmware
    {
        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Expired firmware',
            new FirmwareVersion('1.0.0'),
        );

        $firmware->startGeneration(
            new FirmwareGenerationConfiguration(
                FirmwareTargetType::MCU,
                'esp32',
                'esp32-devkit',
                'esp-idf',
                'esp-idf',
                [],
            ),
            new FirmwareGenerationSnapshot(['project_id' => 'test-project']),
            FirmwareGenerationAttemptId::generate(),
        );

        $firmware->renewGenerationLease(
            $firmware->getGenerationAttemptId(),
            120,
            new \DateTimeImmutable('-10 minutes'),
        );

        return $firmware;
    }

    private function createExpiredGeneratingAttempt(
        string $firmwareId,
        FirmwareGenerationAttemptId $attemptId,
    ): FirmwareGenerationAttempt {
        $attempt = FirmwareGenerationAttempt::create(
            $firmwareId,
            Uuid::v4()->toRfc4122(),
            new FirmwareGenerationSnapshot(['project_id' => 'test-project']),
            $attemptId,
        );
        $attempt->start(120);

        // Simulate an expired persisted lease without waiting for its timeout.
        $leaseProperty = new \ReflectionProperty(FirmwareGenerationAttempt::class, 'leaseExpiresAt');
        $leaseProperty->setValue($attempt, new \DateTimeImmutable('-2 minutes'));

        return $attempt;
    }
}
