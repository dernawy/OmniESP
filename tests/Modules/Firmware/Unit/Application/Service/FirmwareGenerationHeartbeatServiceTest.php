<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\Service\FirmwareGenerationHeartbeatService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareGenerationHeartbeatServiceTest extends TestCase
{
    public function testItRenewsTheFirmwareLeaseInsideATransaction(): void
    {
        $firmware = $this->createFirmwareGenerating();
        $attemptId = $firmware->getGenerationAttemptId();

        $repository = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $repository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $repository->expects(self::once())
            ->method('save')
            ->with($firmware);

        $transaction->expects(self::once())
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $service = new FirmwareGenerationHeartbeatService(
            $repository,
            $transaction,
        );

        $result = $service->heartbeat(
            $firmware->getId(),
            $attemptId,
            180,
        );

        self::assertSame($firmware, $result);
        self::assertNotNull($firmware->getGenerationHeartbeatAt());
    }

    public function testItSynchronizesThePersistedAttemptHeartbeat(): void
    {
        $firmware = $this->createFirmwareGenerating();
        $attemptId = $firmware->getGenerationAttemptId();
        $attempt = $this->createGeneratingAttempt(
            $firmware->getId(),
            $attemptId,
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $firmwareRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository->expects(self::once())
            ->method('save')
            ->with($firmware);

        $attemptRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($attemptId->getValue())
            ->willReturn($attempt);

        $attemptRepository->expects(self::once())
            ->method('save')
            ->with($attempt);

        $transaction->expects(self::once())
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $service = new FirmwareGenerationHeartbeatService(
            $firmwareRepository,
            $transaction,
            $attemptRepository,
        );

        $result = $service->heartbeat(
            $firmware->getId(),
            $attemptId,
            180,
            42,
            'Generating firmware sources.',
            true,
        );

        self::assertSame($firmware, $result);
        self::assertSame(
            FirmwareGenerationAttemptStatus::GENERATING,
            $attempt->getStatus(),
        );
        self::assertSame(42, $attempt->getProgress());
        self::assertSame(
            'Generating firmware sources.',
            $attempt->getMessage(),
        );
        self::assertNotNull($attempt->getHeartbeatAt());
        self::assertNotNull($attempt->getLeaseExpiresAt());
    }

    public function testItRejectsAHeartbeatFromAnOutdatedGenerationAttempt(): void
    {
        $firmware = $this->createFirmwareGenerating();
        $staleAttemptId = FirmwareGenerationAttemptId::generate();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $firmwareRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository->expects(self::never())
            ->method('save');

        $attemptRepository->expects(self::never())
            ->method('findByIdForUpdate');

        $attemptRepository->expects(self::never())
            ->method('save');

        $transaction->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $service = new FirmwareGenerationHeartbeatService(
            $firmwareRepository,
            $transaction,
            $attemptRepository,
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'This generation worker belongs to an outdated attempt.',
        );

        $service->heartbeat(
            $firmware->getId(),
            $staleAttemptId,
            180,
            50,
            'Stale worker progress must not be published.',
            true,
        );
    }

    public function testItRejectsAMissingPersistedAttemptWhenRequired(): void
    {
        $firmware = $this->createFirmwareGenerating();
        $attemptId = $firmware->getGenerationAttemptId();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $firmwareRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository->expects(self::never())
            ->method('save');

        $attemptRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($attemptId->getValue())
            ->willReturn(null);

        $attemptRepository->expects(self::never())
            ->method('save');

        $transaction->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $service = new FirmwareGenerationHeartbeatService(
            $firmwareRepository,
            $transaction,
            $attemptRepository,
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'The persisted firmware generation attempt could not be found.',
        );

        $service->heartbeat(
            $firmware->getId(),
            $attemptId,
            180,
            42,
            'Generating firmware sources.',
            true,
        );
    }

    public function testItRejectsAnAttemptBelongingToAnotherFirmware(): void
    {
        $firmware = $this->createFirmwareGenerating();
        $attemptId = $firmware->getGenerationAttemptId();

        $attempt = $this->createGeneratingAttempt(
            Uuid::v4()->toRfc4122(),
            $attemptId,
        );

        $this->assertPersistedAttemptIsRejected(
            $firmware,
            $attemptId,
            $attempt,
        );
    }

    public function testItRejectsAnAttemptThatIsNotGenerating(): void
    {
        $firmware = $this->createFirmwareGenerating();
        $attemptId = $firmware->getGenerationAttemptId();

        $attempt = FirmwareGenerationAttempt::create(
            $firmware->getId(),
            Uuid::v4()->toRfc4122(),
            new FirmwareGenerationSnapshot([
                'project_id' => Uuid::v4()->toRfc4122(),
            ]),
            $attemptId,
        );

        self::assertSame(
            FirmwareGenerationAttemptStatus::QUEUED,
            $attempt->getStatus(),
        );

        $this->assertPersistedAttemptIsRejected(
            $firmware,
            $attemptId,
            $attempt,
        );
    }

    public function testItRejectsUnknownFirmware(): void
    {
        $repository = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $repository->expects(self::once())
            ->method('findByIdForUpdate')
            ->willReturn(null);

        $transaction->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $service = new FirmwareGenerationHeartbeatService(
            $repository,
            $transaction,
        );

        $this->expectException(\DomainException::class);

        $service->heartbeat(
            Uuid::v4()->toRfc4122(),
            FirmwareGenerationAttemptId::generate(),
        );
    }

    private function assertPersistedAttemptIsRejected(
        Firmware $firmware,
        FirmwareGenerationAttemptId $attemptId,
        FirmwareGenerationAttempt $attempt,
    ): void {
        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $firmwareRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository->expects(self::never())
            ->method('save');

        $attemptRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($attemptId->getValue())
            ->willReturn($attempt);

        $attemptRepository->expects(self::never())
            ->method('save');

        $transaction->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $service = new FirmwareGenerationHeartbeatService(
            $firmwareRepository,
            $transaction,
            $attemptRepository,
        );

        try {
            $service->heartbeat(
                $firmware->getId(),
                $attemptId,
                180,
                42,
                'Generating firmware sources.',
                true,
            );

            self::fail('Expected the heartbeat service to reject the persisted attempt.');
        } catch (\DomainException) {
            self::assertTrue(true);
        }
    }

    private function createGeneratingAttempt(
        string $firmwareId,
        FirmwareGenerationAttemptId $attemptId,
    ): FirmwareGenerationAttempt {
        $attempt = FirmwareGenerationAttempt::create(
            $firmwareId,
            Uuid::v4()->toRfc4122(),
            new FirmwareGenerationSnapshot([
                'project_id' => Uuid::v4()->toRfc4122(),
            ]),
            $attemptId,
        );

        $attempt->start(120);

        return $attempt;
    }

    private function createFirmwareGenerating(): Firmware
    {
        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Heartbeat test',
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
            new FirmwareGenerationSnapshot([
                'project_id' => Uuid::v4()->toRfc4122(),
            ]),
            FirmwareGenerationAttemptId::generate(),
        );

        return $firmware;
    }
}
