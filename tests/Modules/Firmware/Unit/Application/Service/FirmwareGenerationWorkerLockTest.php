<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareGenerationContextProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareLibrarySourceProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareSourceGeneratorInterface;
use App\Modules\Firmware\Application\Service\FirmwareGenerationHeartbeatService;
use App\Modules\Firmware\Application\Service\FirmwareGenerationService;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;

final class FirmwareGenerationWorkerLockTest extends TestCase
{
    public function testItDoesNotStartGenerationWhenWorkerLockCannotBeAcquired(): void
    {
        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Worker lock regression test',
            new FirmwareVersion('1.0.0'),
        );

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32',
            'platformio',
            'arduino',
            [],
        );

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => $firmware->getProjectId(),
            'device_id' => $firmware->getDeviceId(),
            'features' => [],
        ]);

        $revision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $configuration,
        );

        $firmware->applyConfigurationRevision($revision);

        $attemptId = FirmwareGenerationAttemptId::generate();

        $attempt = FirmwareGenerationAttempt::create(
            $firmware->getId(),
            $revision->getId(),
            $snapshot,
            $attemptId,
        );

        $firmware->queueGeneration(
            $configuration,
            $snapshot,
            $attemptId,
        );

        $repository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);
        $contextProvider = $this->createMock(FirmwareGenerationContextProviderInterface::class);
        $sourceGenerator = $this->createMock(FirmwareSourceGeneratorInterface::class);
        $artifactStorage = $this->createMock(FirmwareArtifactStorageInterface::class);
        $librarySourceProvider = $this->createMock(FirmwareLibrarySourceProviderInterface::class);
        $transaction = $this->createMock(FirmwareTransactionInterface::class);

        $repository
            ->expects(self::once())
            ->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $repository
            ->expects(self::never())
            ->method('findByIdForUpdate');

        $repository
            ->expects(self::never())
            ->method('save');

        $attemptRepository
            ->expects(self::never())
            ->method('findByIdForUpdate');

        $attemptRepository
            ->expects(self::never())
            ->method('save');

        $contextProvider
            ->expects(self::never())
            ->method('createSnapshot');

        $sourceGenerator
            ->expects(self::never())
            ->method('generate');

        $librarySourceProvider
            ->expects(self::never())
            ->method('provide');

        $artifactStorage
            ->expects(self::once())
            ->method('acquireWorkerLock')
            ->with(
                $firmware->getId(),
                $attemptId->getValue(),
            )
            ->willReturn(false);

        $artifactStorage
            ->expects(self::never())
            ->method('releaseWorkerLock');

        $heartbeatService = new FirmwareGenerationHeartbeatService(
            $repository,
            $transaction,
            $attemptRepository,
        );

        $service = new FirmwareGenerationService(
            $repository,
            $contextProvider,
            $sourceGenerator,
            $librarySourceProvider,
            $artifactStorage,
            $heartbeatService,
            $transaction,
            $this->createPlatformLookup(),
            $attemptRepository,
            $revisionRepository,
        );

        try {
            $service->generate(
                $firmware->getId(),
                $configuration,
                $attemptId,
            );

            self::fail('Generation should fail when the worker lock is unavailable.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString(
                'worker lock could not be acquired',
                $exception->getMessage(),
            );
        }

        self::assertSame(
            'queued',
            $firmware->getStatus()->value,
            'The firmware must remain QUEUED when worker lock acquisition fails.',
        );

        self::assertTrue(
            $firmware->getGenerationAttemptId()?->equals($attemptId),
        );

        self::assertSame(
            'QUEUED',
            $attempt->getStatus()->value,
            'The persisted attempt must remain QUEUED until a worker starts it.',
        );

        self::assertNull($firmware->getGenerationStartedAt());
    }

    private function createPlatformLookup(): PlatformLookupInterface
    {
        $platformLookup = $this->createMock(PlatformLookupInterface::class);

        $platformLookup
            ->expects(self::once())
            ->method('exists')
            ->with('esp32')
            ->willReturn(true);

        return $platformLookup;
    }
}
