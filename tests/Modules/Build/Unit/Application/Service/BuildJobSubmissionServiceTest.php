<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Application\Service;

use App\Modules\Build\Application\Contract\BuildJobDispatcherInterface;
use App\Modules\Build\Application\Service\BuildJobSubmissionService;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BuildJobSubmissionServiceTest extends TestCase
{
    /**
     * @return array{
     *     firmware: Firmware,
     *     revision: FirmwareConfigurationRevision,
     *     attempt: FirmwareGenerationAttempt
     * }
     */
    private function generatedFixture(bool $completeAttempt = true, ?FirmwareGenerationSnapshot $attemptSnapshot = null,): array {

        $firmware = Firmware::create(
            '22222222-2222-4222-8222-222222222222',
            '33333333-3333-4333-8333-333333333333',
            'Test',
            new FirmwareVersion('1.0.0'),
        );

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32dev',
            'platformio',
            'arduino',
            [
                'build_environment' => 'esp32dev',
            ],
        );

        $revision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $configuration,
        );

        $firmware->applyConfigurationRevision($revision);

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => 'test',
        ]);

        $attemptId = FirmwareGenerationAttemptId::generate();

        $firmware->startGeneration(
            $configuration,
            $snapshot,
            $attemptId,
        );

        $attemptSnapshot ??= $snapshot;

        $attempt = FirmwareGenerationAttempt::create(
            $firmware->getId(),
            $revision->getId(),
            $attemptSnapshot,
            $attemptId,
        );

        $attempt->start(120);

        $source = new FirmwareSourceFile(
            'platformio.ini',
            '[env:esp32dev]',
        );

        $metadata = FirmwareSourceFileMetadata::fromSourceFile($source);

        $firmware->completeGeneration(
            [$metadata],
            $attemptId,
        );

        if ($completeAttempt) {
            $attempt->complete([$metadata]);
        }

        return [
            'firmware' => $firmware,
            'revision' => $revision,
            'attempt' => $attempt,
        ];
    }

    private function createService(
        BuildJobRepositoryInterface $repository,
        BuildJobDispatcherInterface $dispatcher,
        PlatformLookupInterface $platformLookup,
        FirmwareRepositoryInterface $firmwares,
        FirmwareTransactionInterface $transaction,
        FirmwareGenerationAttemptRepositoryInterface $attempts,
        FirmwareConfigurationRevisionRepositoryInterface $revisions,
    ): BuildJobSubmissionService {
        return new BuildJobSubmissionService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );
    }

    /**
     * @param array{
     *     firmware: Firmware,
     *     revision: FirmwareConfigurationRevision,
     *     attempt: FirmwareGenerationAttempt
     * } $fixture
     * @param \PHPUnit\Framework\MockObject\MockObject&FirmwareRepositoryInterface $firmwares
     * @param \PHPUnit\Framework\MockObject\MockObject&FirmwareGenerationAttemptRepositoryInterface $attempts
     * @param \PHPUnit\Framework\MockObject\MockObject&FirmwareConfigurationRevisionRepositoryInterface $revisions
     */
    private function configureSuccessfulRepositories(
        array $fixture,
        FirmwareRepositoryInterface $firmwares,
        FirmwareGenerationAttemptRepositoryInterface $attempts,
        FirmwareConfigurationRevisionRepositoryInterface $revisions,
    ): void {
        $firmware = $fixture['firmware'];
        $attempt = $fixture['attempt'];
        $revision = $fixture['revision'];

        $firmwares
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $attempts
            ->method('findByIdForUpdate')
            ->with($attempt->getId())
            ->willReturn($attempt);

        $revisions
            ->method('findById')
            ->with($revision->getId())
            ->willReturn($revision);
    }

    public function testItPersistsAndDispatchesAQueuedJobBoundToTheGeneratedAttempt(): void
    {
        $fixture = $this->generatedFixture();

        $firmware = $fixture['firmware'];
        $revision = $fixture['revision'];
        $attempt = $fixture['attempt'];

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $this->configureSuccessfulRepositories(
            $fixture,
            $firmwares,
            $attempts,
            $revisions,
        );

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $platformLookup
            ->expects(self::once())
            ->method('isSelectable')
            ->with('ESP32')
            ->willReturn(true);

        $repository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (BuildJob $job): bool =>
                    $job->getStatus()->value === 'QUEUED'
                    && $job->getFirmwareId() === $firmware->getId()
                    && $job->getConfigurationRevisionId() === $revision->getId()
                    && $job->getGenerationAttemptId() === $attempt->getId()
                    && $job->getGenerationSnapshotChecksum() === $attempt->getSnapshotChecksum(),
            ));

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->with(self::isType('string'));

        $service = $this->createService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );

        $job = $service->submit(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
        );

        self::assertSame('ESP32', $job->getTarget()->platformCode);
        self::assertSame('esp32dev', $job->getTarget()->environment);
        self::assertSame($revision->getId(), $job->getConfigurationRevisionId());
        self::assertSame($attempt->getId(), $job->getGenerationAttemptId());
        self::assertSame(
            $attempt->getSnapshotChecksum(),
            $job->getGenerationSnapshotChecksum(),
        );
    }

    public function testItRejectsBuildEnvironmentThatDiffersFromImmutableConfiguration(): void
    {
        $fixture = $this->generatedFixture();

        $firmware = $fixture['firmware'];

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $this->configureSuccessfulRepositories(
            $fixture,
            $firmwares,
            $attempts,
            $revisions,
        );

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $platformLookup
            ->method('isSelectable')
            ->with('ESP32')
            ->willReturn(true);

        $repository->expects(self::never())->method('save');
        $dispatcher->expects(self::never())->method('dispatch');

        $service = $this->createService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The build target does not match the immutable firmware generation configuration.',
        );

        $service->submit(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32'),
        );
    }

    public function testItRejectsAnUnselectablePlatformBeforePersisting(): void
    {
        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $platformLookup
            ->expects(self::once())
            ->method('isSelectable')
            ->with('ESP32')
            ->willReturn(false);

        $repository->expects(self::never())->method('save');
        $dispatcher->expects(self::never())->method('dispatch');
        $transaction->expects(self::never())->method('transactional');

        $service = $this->createService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );

        $this->expectException(DomainException::class);

        $service->submit(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('ESP32', 'esp32dev'),
        );
    }

    public function testItLeavesThePersistedJobWhenDispatchFails(): void
    {
        $fixture = $this->generatedFixture();
        $firmware = $fixture['firmware'];

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $this->configureSuccessfulRepositories(
            $fixture,
            $firmwares,
            $attempts,
            $revisions,
        );

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $platformLookup
            ->method('isSelectable')
            ->willReturn(true);

        $repository
            ->expects(self::once())
            ->method('save');

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->willThrowException(new RuntimeException('Transport unavailable'));

        $service = $this->createService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );

        $this->expectException(RuntimeException::class);

        $service->submit(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
        );
    }

    public function testItRejectsACompletedFirmwareWithoutItsPersistedAttempt(): void
    {
        $fixture = $this->generatedFixture();
        $firmware = $fixture['firmware'];

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $firmwares
            ->method('findByIdForUpdate')
            ->willReturn($firmware);

        $attempts
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($fixture['attempt']->getId())
            ->willReturn(null);

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $platformLookup->method('isSelectable')->willReturn(true);

        $repository->expects(self::never())->method('save');
        $dispatcher->expects(self::never())->method('dispatch');
        $revisions->expects(self::never())->method('findById');

        $service = $this->createService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );

        $this->expectException(DomainException::class);

        $service->submit(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
        );
    }

    public function testItRejectsAnAttemptThatHasNotCompletedGeneration(): void
    {
        $fixture = $this->generatedFixture(completeAttempt: false);
        $firmware = $fixture['firmware'];

        self::assertSame(
            FirmwareGenerationAttemptStatus::GENERATING,
            $fixture['attempt']->getStatus(),
        );

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $this->configureSuccessfulRepositories(
            $fixture,
            $firmwares,
            $attempts,
            $revisions,
        );

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $platformLookup->method('isSelectable')->willReturn(true);

        $repository->expects(self::never())->method('save');
        $dispatcher->expects(self::never())->method('dispatch');

        $service = $this->createService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );

        $this->expectException(DomainException::class);

        $service->submit(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
        );
    }

    public function testItRejectsAnAttemptWithADifferentSnapshotChecksum(): void
    {
        $fixture = $this->generatedFixture(
            attemptSnapshot: new FirmwareGenerationSnapshot([
                'project_id' => 'different-snapshot',
            ]),
        );

        $firmware = $fixture['firmware'];

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $this->configureSuccessfulRepositories(
            $fixture,
            $firmwares,
            $attempts,
            $revisions,
        );

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $platformLookup->method('isSelectable')->willReturn(true);

        $repository->expects(self::never())->method('save');
        $dispatcher->expects(self::never())->method('dispatch');

        $service = $this->createService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );

        $this->expectException(DomainException::class);

        $service->submit(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
        );
    }

    public function testItRetriesFailedCompilationWithTheSameImmutableGenerationAttempt(): void
    {
        $fixture = $this->generatedFixture();

        $firmware = $fixture['firmware'];
        $revision = $fixture['revision'];
        $attempt = $fixture['attempt'];

        $failedJob = BuildJob::create(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
            null,
            $revision->getId(),
            $attempt->getId(),
            $attempt->getSnapshotChecksum(),
        );

        $failedJob->start();
        $failedJob->fail(
            BuildResult::failure(1, 150, '', 'PlatformIO compilation failed.'),
            'PlatformIO compilation failed.',
        );

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $this->configureSuccessfulRepositories(
            $fixture,
            $firmwares,
            $attempts,
            $revisions,
        );

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $platformLookup
            ->method('isSelectable')
            ->with('ESP32')
            ->willReturn(true);

        $repository
            ->expects(self::once())
            ->method('hasActiveByProjectAndFirmware')
            ->with($firmware->getProjectId(), $firmware->getId())
            ->willReturn(false);

        $queuedJob = null;

        $repository
            ->expects(self::once())
            ->method('save')
            ->willReturnCallback(
                static function (BuildJob $job) use (&$queuedJob): void {
                    $queuedJob = $job;
                },
            );

        $dispatchedJobId = null;

        $dispatcher
            ->expects(self::once())
            ->method('dispatch')
            ->willReturnCallback(
                static function (string $jobId) use (&$dispatchedJobId): void {
                    $dispatchedJobId = $jobId;
                },
            );

        $service = $this->createService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );

        $retryJob = $service->submit(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
        );

        self::assertSame(BuildStatus::FAILED, $failedJob->getStatus());

        self::assertInstanceOf(BuildJob::class, $queuedJob);
        self::assertNotSame($failedJob->getId(), $retryJob->getId());
        self::assertSame(BuildStatus::QUEUED, $retryJob->getStatus());

        self::assertSame($revision->getId(), $retryJob->getConfigurationRevisionId());
        self::assertSame($attempt->getId(), $retryJob->getGenerationAttemptId());
        self::assertSame(
            $attempt->getSnapshotChecksum(),
            $retryJob->getGenerationSnapshotChecksum(),
        );

        self::assertSame('ESP32', $retryJob->getTarget()->platformCode);
        self::assertSame('esp32dev', $retryJob->getTarget()->environment);
        self::assertSame($retryJob->getId(), $dispatchedJobId);
    }

    public function testItRejectsAnotherBuildWhileAFirmwareBuildIsActive(): void
    {
        $fixture = $this->generatedFixture();

        $firmware = $fixture['firmware'];

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $this->configureSuccessfulRepositories(
            $fixture,
            $firmwares,
            $attempts,
            $revisions,
        );

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $platformLookup
            ->method('isSelectable')
            ->willReturn(true);

        $repository
            ->expects(self::once())
            ->method('hasActiveByProjectAndFirmware')
            ->with($firmware->getProjectId(), $firmware->getId())
            ->willReturn(true);

        $repository->expects(self::never())->method('save');
        $dispatcher->expects(self::never())->method('dispatch');

        $attempts->expects(self::never())->method('findByIdForUpdate');
        $revisions->expects(self::never())->method('findById');

        $service = $this->createService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'A build is already queued or running for this firmware.',
        );

        $service->submit(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
        );
    }

    public function testItRequiresNewGenerationAfterFirmwareIsReopened(): void
    {
        $fixture = $this->generatedFixture();

        $firmware = $fixture['firmware'];
        $firmware->reopen();

        $repository = $this->createMock(BuildJobRepositoryInterface::class);
        $dispatcher = $this->createMock(BuildJobDispatcherInterface::class);
        $platformLookup = $this->createMock(PlatformLookupInterface::class);
        $firmwares = $this->createMock(FirmwareRepositoryInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);
        $attempts = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisions = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $firmwares
            ->expects(self::once())
            ->method('findByIdForUpdate')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $transaction
            ->method('transactional')
            ->willReturnCallback(
                static fn (callable $operation): mixed => $operation(),
            );

        $platformLookup
            ->method('isSelectable')
            ->willReturn(true);

        $repository->expects(self::never())->method('save');
        $repository->expects(self::never())->method('hasActiveByProjectAndFirmware');
        $dispatcher->expects(self::never())->method('dispatch');

        $attempts->expects(self::never())->method('findByIdForUpdate');
        $revisions->expects(self::never())->method('findById');

        $service = $this->createService(
            $repository,
            $dispatcher,
            $platformLookup,
            $firmwares,
            $transaction,
            $attempts,
            $revisions,
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'Generated firmware source is required before compilation.',
        );

        $service->submit(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
        );
    }
}
