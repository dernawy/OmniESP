<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareGenerationContextProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareLibrarySourceProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareSourceGeneratorInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\Service\FirmwareGenerationHeartbeatService;
use App\Modules\Firmware\Application\Service\FirmwareGenerationService;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareQueuedGenerationServiceTest extends TestCase
{
    /**
     * @throws \Throwable
     */
    public function testItGeneratesUsingThePersistedAttemptAndImmutableRevision(): void
    {
        [$firmware, $configuration, $snapshot, $revision, $attemptId, $attempt] = $this->createQueuedGeneration();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $sourceGenerator = $this->createMock(FirmwareSourceGeneratorInterface::class);
        $librarySourceProvider = $this->createMock(FirmwareLibrarySourceProviderInterface::class);
        $artifactStorage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);

        $sourceFile = new FirmwareSourceFile('src/main.cpp', 'void setup() {}');

        $transaction->method('transactional')->willReturnCallback(
            static fn (callable $operation): mixed => $operation(),
        );

        $firmwareRepository->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $firmwareRepository->method('save');

        $attemptRepository->expects(self::exactly(8))
            ->method('findByIdForUpdate')
            ->with($attemptId->getValue())
            ->willReturn($attempt);

        $revisionRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($revision->getId())
            ->willReturn($revision);

        $contextProvider->expects(self::never())->method('createSnapshot');

        $platformLookup->expects(self::once())
            ->method('exists')
            ->with($configuration->platformCode)
            ->willReturn(true);

        $sourceGenerator->expects(self::once())
            ->method('generate')
            ->with($configuration, $snapshot)
            ->willReturn([$sourceFile]);

        $librarySourceProvider->method('provide')
            ->with($snapshot)
            ->willReturn([]);

        $artifactStorage->expects(self::once())
            ->method('acquireWorkerLock')
            ->with($firmware->getId(), $attemptId->getValue())
            ->willReturn(true);

        $artifactStorage->expects(self::once())
            ->method('store')
            ->with($firmware->getId(), $attemptId->getValue(), $sourceFile);

        $artifactStorage->expects(self::once())
            ->method('releaseWorkerLock')
            ->with($firmware->getId(), $attemptId->getValue());

        $heartbeatService = new FirmwareGenerationHeartbeatService(
            $firmwareRepository,
            $transaction,
            $attemptRepository,
        );

        $service = new FirmwareGenerationService(
            $firmwareRepository,
            $contextProvider,
            $sourceGenerator,
            $librarySourceProvider,
            $artifactStorage,
            $heartbeatService,
            $transaction,
            $platformLookup,
            $attemptRepository,
            $revisionRepository,
        );

        $result = $service->generateQueued(
            $firmware->getId(),
            $attemptId,
        );

        self::assertSame($firmware, $result);
        self::assertSame(FirmwareStatus::GENERATED, $result->getStatus());
        self::assertSame($attemptId->getValue(), $result->getGenerationAttemptId()?->getValue());
        self::assertNotNull($result->getManifestChecksum());
        self::assertCount(1, $result->getSourceFiles());
    }

    /**
     * @throws \Throwable
     */
    public function testItRejectsAnUnknownPersistedAttempt(): void
    {
        [$firmware, , , , $attemptId] = $this->createQueuedGeneration();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction->method('transactional')->willReturnCallback(
            static fn (callable $operation): mixed => $operation(),
        );

        $firmwareRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $attemptRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($attemptId->getValue())
            ->willReturn(null);

        $revisionRepository->expects(self::never())->method('findByIdForUpdate');

        $service = $this->createService(
            $firmwareRepository,
            $attemptRepository,
            $revisionRepository,
            $transaction,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The persisted firmware generation attempt could not be found.',
        );

        $service->generateQueued($firmware->getId(), $attemptId);
    }

    /**
     * @throws \Throwable
     */
    public function testItRejectsAnAttemptThatDoesNotMatchTheQueuedFirmware(): void
    {
        [$firmware, , , , $attemptId] = $this->createQueuedGeneration();

        $wrongAttemptId = FirmwareGenerationAttemptId::generate();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction->method('transactional')->willReturnCallback(
            static fn (callable $operation): mixed => $operation(),
        );

        $firmwareRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $attemptRepository->expects(self::never())->method('findByIdForUpdate');
        $revisionRepository->expects(self::never())->method('findByIdForUpdate');

        $service = $this->createService(
            $firmwareRepository,
            $attemptRepository,
            $revisionRepository,
            $transaction,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The queued firmware does not reference the requested generation attempt.',
        );

        $service->generateQueued($firmware->getId(), $wrongAttemptId);
    }

    public function testItFailsQueuedFirmwareAndItsPersistedAttemptAtomically(): void
    {
        [$firmware, , , , $attemptId, $attempt] = $this->createQueuedGeneration();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $lockOrder = [];

        $transaction->expects(self::once())
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $firmwareRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturnCallback(
                static function () use ($firmware, &$lockOrder): Firmware {
                    $lockOrder[] = 'firmware';

                    return $firmware;
                },
            );

        $attemptRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($attemptId->getValue())
            ->willReturnCallback(
                static function () use ($attempt, &$lockOrder): FirmwareGenerationAttempt {
                    $lockOrder[] = 'attempt';

                    return $attempt;
                },
            );

        $firmwareRepository->expects(self::once())
            ->method('save')
            ->with($firmware);

        $attemptRepository->expects(self::once())
            ->method('save')
            ->with($attempt);

        $service = $this->createService(
            $firmwareRepository,
            $attemptRepository,
            $revisionRepository,
            $transaction,
        );

        $result = $service->failQueuedGeneration(
            $firmware->getId(),
            $attemptId,
            'Firmware generation could not start.',
        );

        self::assertTrue($result);
        self::assertSame(['firmware', 'attempt'], $lockOrder);

        self::assertSame(FirmwareStatus::INVALID, $firmware->getStatus());
        self::assertSame(
            FirmwareGenerationAttemptStatus::FAILED,
            $attempt->getStatus(),
        );

        self::assertSame(
            'Firmware generation could not start.',
            $attempt->getError(),
        );

        self::assertNotNull($attempt->getFinishedAt());
    }

    public function testItDoesNotFailFirmwareForAStaleQueuedAttemptMessage(): void
    {
        [$firmware, , , , $currentAttemptId] = $this->createQueuedGeneration();

        $staleAttemptId = FirmwareGenerationAttemptId::generate();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction->method('transactional')->willReturnCallback(
            static fn (callable $operation): mixed => $operation(),
        );

        $firmwareRepository->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        // A stale message must not even load or lock the newer attempt.
        $attemptRepository->expects(self::never())
            ->method('findByIdForUpdate');

        $firmwareRepository->expects(self::never())->method('save');
        $attemptRepository->expects(self::never())->method('save');

        $service = $this->createService(
            $firmwareRepository,
            $attemptRepository,
            $revisionRepository,
            $transaction,
        );

        $result = $service->failQueuedGeneration(
            $firmware->getId(),
            $staleAttemptId,
            'Stale worker message.',
        );

        self::assertFalse($result);
        self::assertSame(FirmwareStatus::QUEUED, $firmware->getStatus());
        self::assertSame(
            $currentAttemptId->getValue(),
            $firmware->getGenerationAttemptId()?->getValue(),
        );
    }

    public function testItDoesNotFailAnAlreadyInactivePersistedAttempt(): void
    {
        [$firmware, , , , $attemptId, $attempt] = $this->createQueuedGeneration();

        // Simulate an attempt that has already reached a terminal state.
        $attempt->fail('Already failed.');

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $transaction->method('transactional')->willReturnCallback(static fn (callable $operation): mixed => $operation(),);

        $firmwareRepository->expects(self::once())->method('findByIdForUpdate')->with($firmware->getId())->willReturn($firmware);

        $attemptRepository->expects(self::once())->method('findByIdForUpdate')->with($attemptId->getValue())->willReturn($attempt);

        $firmwareRepository->expects(self::never())->method('save');
        $attemptRepository->expects(self::never())->method('save');

        $service = $this->createService($firmwareRepository, $attemptRepository, $revisionRepository, $transaction,);

        $result = $service->failQueuedGeneration($firmware->getId(), $attemptId, 'A later failure message.',);

        self::assertFalse($result);
        self::assertSame(FirmwareStatus::QUEUED, $firmware->getStatus());
        self::assertSame(FirmwareGenerationAttemptStatus::FAILED, $attempt->getStatus(),);
        self::assertSame('Already failed.', $attempt->getError());
    }

    /**
     * @return array{
     *     Firmware,
     *     FirmwareGenerationConfiguration,
     *     FirmwareGenerationSnapshot,
     *     FirmwareConfigurationRevision,
     *     FirmwareGenerationAttemptId,
     *     FirmwareGenerationAttempt
     * }
     */
    private function createQueuedGeneration(): array
    {
        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Queued generation test',
            new FirmwareVersion('1.0.0'),
        );

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32dev',
            'platformio',
            'arduino',
            ['board' => 'esp32dev'],
        );

        $revision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $configuration,
        );

        $firmware->applyConfigurationRevision($revision);

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => $firmware->getProjectId(),
            'device_id' => $firmware->getDeviceId(),
            'features' => [],
        ]);

        $attemptId = FirmwareGenerationAttemptId::generate();

        $firmware->queueGeneration(
            $configuration,
            $snapshot,
            $attemptId,
        );

        $attempt = FirmwareGenerationAttempt::create(
            $firmware->getId(),
            $revision->getId(),
            $snapshot,
            $attemptId,
        );

        return [
            $firmware,
            $configuration,
            $snapshot,
            $revision,
            $attemptId,
            $attempt,
        ];
    }

    private function createService(
        FirmwareRepositoryInterface $firmwareRepository,
        FirmwareGenerationAttemptRepositoryInterface $attemptRepository,
        FirmwareConfigurationRevisionRepositoryInterface $revisionRepository,
        FirmwareTransactionInterface $transaction,
    ): FirmwareGenerationService {
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $sourceGenerator = $this->createMock(FirmwareSourceGeneratorInterface::class);
        $librarySourceProvider = $this->createMock(FirmwareLibrarySourceProviderInterface::class);
        $artifactStorage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);

        $heartbeatService = new FirmwareGenerationHeartbeatService(
            $firmwareRepository,
            $transaction,
        );

        return new FirmwareGenerationService(
            $firmwareRepository,
            $contextProvider,
            $sourceGenerator,
            $librarySourceProvider,
            $artifactStorage,
            $heartbeatService,
            $transaction,
            $platformLookup,
            $attemptRepository,
            $revisionRepository,
        );
    }
}
