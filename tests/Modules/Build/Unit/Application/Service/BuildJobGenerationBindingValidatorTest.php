<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Application\Service;

use App\Modules\Build\Application\Service\BuildJobGenerationBindingValidator;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use DomainException;
use PHPUnit\Framework\TestCase;

final class BuildJobGenerationBindingValidatorTest extends TestCase
{
    private const FIRMWARE_ID = '11111111-1111-4111-8111-111111111111';
    private const PROJECT_ID = '22222222-2222-4222-8222-222222222222';
    private const DEVICE_ID = '33333333-3333-4333-8333-333333333333';
    private const REVISION_ID = '44444444-4444-4444-8444-444444444444';

    /**
     * @throws \JsonException
     */
    public function testItAcceptsTheExactGeneratedRevisionAndAttemptBinding(): void
    {
        [$firmware, $revision, $attempt, $snapshot] = $this->createGeneratedFixture();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $firmwareRepository
            ->expects(self::once())
            ->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $attemptRepository
            ->expects(self::once())
            ->method('findById')
            ->with($attempt->getId())
            ->willReturn($attempt);

        $revisionRepository
            ->expects(self::once())
            ->method('findById')
            ->with($revision->getId())
            ->willReturn($revision);

        $validator = new BuildJobGenerationBindingValidator(
            $firmwareRepository,
            $attemptRepository,
            $revisionRepository,
        );

        $validator->validate($this->createBoundJob(
            $firmware->getId(),
            $revision->getId(),
            $attempt->getId(),
            $snapshot->getChecksum(),
        ));

        self::assertTrue($revision->verifyIntegrity());
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsBuildJobWithEnvironmentDifferentFromImmutableConfiguration(): void
    {
        [$firmware, $revision, $attempt, $snapshot] = $this->createGeneratedFixture();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $firmwareRepository
            ->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $attemptRepository
            ->method('findById')
            ->with($attempt->getId())
            ->willReturn($attempt);

        $revisionRepository
            ->method('findById')
            ->with($revision->getId())
            ->willReturn($revision);

        $validator = new BuildJobGenerationBindingValidator(
            $firmwareRepository,
            $attemptRepository,
            $revisionRepository,
        );

        $job = $this->createBoundJob(
            $firmware->getId(),
            $revision->getId(),
            $attempt->getId(),
            $snapshot->getChecksum(),
            'esp32',
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(
            'The build target does not match the immutable firmware generation configuration.',
        );

        $validator->validate($job);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAJobBoundToAnOutdatedGenerationAttempt(): void
    {
        [$firmware, $revision, $attempt, $snapshot] = $this->createGeneratedFixture();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $firmwareRepository
            ->method('findById')
            ->willReturn($firmware);

        $attemptRepository
            ->expects(self::never())
            ->method('findById');

        $validator = new BuildJobGenerationBindingValidator(
            $firmwareRepository,
            $attemptRepository,
            $revisionRepository,
        );

        $job = $this->createBoundJob(
            $firmware->getId(),
            $revision->getId(),
            '55555555-5555-4555-8555-555555555555',
            $snapshot->getChecksum(),
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('outdated firmware generation attempt');

        $validator->validate($job);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAJobWithAChangedSnapshotChecksum(): void
    {
        [$firmware, $revision, $attempt] = $this->createGeneratedFixture();

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $firmwareRepository
            ->method('findById')
            ->willReturn($firmware);

        $attemptRepository
            ->method('findById')
            ->willReturn($attempt);

        $validator = new BuildJobGenerationBindingValidator(
            $firmwareRepository,
            $attemptRepository,
            $revisionRepository,
        );

        $job = $this->createBoundJob(
            $firmware->getId(),
            $revision->getId(),
            $attempt->getId(),
            str_repeat('f', 64),
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('snapshot does not match the build job');

        $validator->validate($job);
    }

    /**
     * @throws \JsonException
     */
    public function testItRejectsAnUnboundBuildJob(): void
    {
        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $revisionRepository = $this->createMock(FirmwareConfigurationRevisionRepositoryInterface::class);

        $firmwareRepository->expects(self::never())->method('findById');
        $attemptRepository->expects(self::never())->method('findById');
        $revisionRepository->expects(self::never())->method('findById');

        $validator = new BuildJobGenerationBindingValidator(
            $firmwareRepository,
            $attemptRepository,
            $revisionRepository,
        );

        $job = BuildJob::create(
            self::FIRMWARE_ID,
            self::PROJECT_ID,
            new BuildTarget('ESP32', 'esp32dev'),
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('not bound to an immutable firmware configuration revision');

        $validator->validate($job);
    }

    /**
     * @return array{
     *     Firmware,
     *     FirmwareConfigurationRevision,
     *     FirmwareGenerationAttempt,
     *     FirmwareGenerationSnapshot
     * }
     * @throws \JsonException
     */
    private function createGeneratedFixture(): array
    {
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

        $firmware = Firmware::create(
            self::PROJECT_ID,
            self::DEVICE_ID,
            'Build binding test',
            new FirmwareVersion('1.0.0'),
        );

        $revision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $configuration,
        );

        $firmware->applyConfigurationRevision($revision);

        $snapshot = new FirmwareGenerationSnapshot([
            'configuration' => $configuration->toArray(),
            'test_input' => 'immutable-generation-input',
        ]);

        $attemptId = FirmwareGenerationAttemptId::generate();

        $attempt = FirmwareGenerationAttempt::create(
            $firmware->getId(),
            $revision->getId(),
            $snapshot,
            $attemptId,
        );

        $firmware->queueGeneration($configuration, $snapshot, $attemptId);

        $attempt->start();
        $firmware->startGeneration($configuration, $snapshot, $attemptId);

        $files = [
            new FirmwareSourceFileMetadata(
                'src/main.cpp',
                hash('sha256', 'test firmware source'),
                strlen('test firmware source'),
            ),
        ];

        $attempt->complete($files);
        $firmware->completeGeneration($files, $attemptId);

        return [$firmware, $revision, $attempt, $snapshot];
    }

    private function createBoundJob(string $firmwareId, string $revisionId, string $attemptId, string $snapshotChecksum, string $environment = 'esp32dev',): BuildJob {

        return BuildJob::create(
            $firmwareId,
            self::PROJECT_ID,
            new BuildTarget('ESP32', $environment),
            null,
            $revisionId,
            $attemptId,
            $snapshotChecksum,
        );
    }
}
