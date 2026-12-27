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
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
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

    private function createConfiguration(): FirmwareGenerationConfiguration
    {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'platformio',
            'arduino',
        );
    }
}
