<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Infrastructure\Source;

use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Build\Infrastructure\Source\FirmwareBuildSourceProvider;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use DomainException;
use PHPUnit\Framework\TestCase;
use Random\RandomException;
use Symfony\Component\Uid\Uuid;

final class FirmwareBuildSourceProviderTest extends TestCase
{
    private string $sourceRoot;

    /**
     * @throws RandomException
     */
    protected function setUp(): void
    {
        $this->sourceRoot = sys_get_temp_dir()
            . '/omni-build-source-provider-'
            . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->sourceRoot)) {
            @rmdir($this->sourceRoot);
        }
    }

    /**
     * @return array{
     *     firmware: Firmware,
     *     revision: FirmwareConfigurationRevision,
     *     attempt: FirmwareGenerationAttempt,
     *     attempt_id: FirmwareGenerationAttemptId,
     *     metadata: FirmwareSourceFileMetadata,
     *     contents: string
     * }
     * @throws \JsonException
     */
    private function createGeneratedFixture(
        ?FirmwareGenerationAttemptId $attemptId = null,
    ): array {
        $attemptId ??= FirmwareGenerationAttemptId::generate();

        $firmware = Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Test firmware',
            new FirmwareVersion('1.0.0'),
        );

        $configuration = new FirmwareGenerationConfiguration(
            FirmwareTargetType::MCU,
            'esp32',
            'esp32-devkit',
            'esp-idf',
            'esp-idf',
            [],
        );

        $revision = FirmwareConfigurationRevision::create(
            $firmware->getId(),
            1,
            $configuration,
        );

        $firmware->applyConfigurationRevision($revision);

        $snapshot = new FirmwareGenerationSnapshot([
            'project_id' => 'test-project',
            'features' => [],
        ]);

        $contents = "[env:esp32dev]\n";

        $metadata = FirmwareSourceFileMetadata::fromSourceFile(
            new FirmwareSourceFile('platformio.ini', $contents),
        );

        $firmware->queueGeneration($configuration, $snapshot, $attemptId);
        $firmware->startGeneration($configuration, $snapshot, $attemptId);
        $firmware->completeGeneration([$metadata], $attemptId);

        $attempt = FirmwareGenerationAttempt::create(
            $firmware->getId(),
            $revision->getId(),
            $snapshot,
            $attemptId,
        );

        $attempt->start();
        $attempt->complete([$metadata]);

        return [
            'firmware' => $firmware,
            'revision' => $revision,
            'attempt' => $attempt,
            'attempt_id' => $attemptId,
            'metadata' => $metadata,
            'contents' => $contents,
        ];
    }

    private function createJob(
        Firmware $firmware,
        string $revisionId,
        string $attemptId,
        string $snapshotChecksum,
    ): BuildJob {
        return BuildJob::create(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
            null,
            $revisionId,
            $attemptId,
            $snapshotChecksum,
        );
    }

    private function createProvider(
        FirmwareRepositoryInterface $firmwareRepository,
        FirmwareGenerationAttemptRepositoryInterface $attemptRepository,
        FirmwareArtifactStorageInterface $storage,
    ): FirmwareBuildSourceProvider {
        return new FirmwareBuildSourceProvider(
            $firmwareRepository,
            $attemptRepository,
            $storage,
            $this->sourceRoot,
        );
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testItMaterializesTheExactCurrentGenerationAttempt(): void
    {
        $fixture = $this->createGeneratedFixture();

        $firmware = $fixture['firmware'];
        $revision = $fixture['revision'];
        $attempt = $fixture['attempt'];
        $attemptId = $fixture['attempt_id']->getValue();

        $job = $this->createJob(
            $firmware,
            $revision->getId(),
            $attemptId,
            $attempt->getSnapshotChecksum(),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $firmwareRepository
            ->expects(self::once())
            ->method('findById')
            ->with($firmware->getId())
            ->willReturn($firmware);

        $attemptRepository
            ->expects(self::once())
            ->method('findById')
            ->with($attemptId)
            ->willReturn($attempt);

        $storage
            ->expects(self::once())
            ->method('read')
            ->with($firmware->getId(), $attemptId, 'platformio.ini')
            ->willReturn($fixture['contents']);

        $provider = $this->createProvider(
            $firmwareRepository,
            $attemptRepository,
            $storage,
        );

        $sourceDirectory = $provider->getSourceDirectory($job);

        self::assertFileExists($sourceDirectory . DIRECTORY_SEPARATOR . 'platformio.ini');
        self::assertSame(
            $fixture['contents'],
            file_get_contents($sourceDirectory . DIRECTORY_SEPARATOR . 'platformio.ini'),
        );

        $provider->cleanup($sourceDirectory);

        self::assertDirectoryDoesNotExist($sourceDirectory);
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testItRejectsAnUnboundBuildJob(): void
    {
        $job = BuildJob::create(
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('ESP32', 'esp32dev'),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $firmwareRepository->expects(self::never())->method('findById');
        $attemptRepository->expects(self::never())->method('findById');
        $storage->expects(self::never())->method('read');

        $provider = $this->createProvider(
            $firmwareRepository,
            $attemptRepository,
            $storage,
        );

        $this->expectException(DomainException::class);

        $provider->getSourceDirectory($job);
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testItRejectsAnAttemptBelongingToAnotherFirmware(): void
    {
        $sharedAttemptId = FirmwareGenerationAttemptId::generate();

        $jobFixture = $this->createGeneratedFixture($sharedAttemptId);
        $attemptFixture = $this->createGeneratedFixture($sharedAttemptId);

        $firmware = $jobFixture['firmware'];
        $attempt = $attemptFixture['attempt'];
        $attemptId = $sharedAttemptId->getValue();

        $job = $this->createJob(
            $firmware,
            $jobFixture['revision']->getId(),
            $attemptId,
            $attempt->getSnapshotChecksum(),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $firmwareRepository->method('findById')->willReturn($firmware);

        $attemptRepository
            ->expects(self::once())
            ->method('findById')
            ->with($attemptId)
            ->willReturn($attempt);

        $storage->expects(self::never())->method('read');

        $provider = $this->createProvider(
            $firmwareRepository,
            $attemptRepository,
            $storage,
        );

        $this->expectException(DomainException::class);

        $provider->getSourceDirectory($job);
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testItRejectsAnAttemptThatIsNoLongerCurrent(): void
    {
        $fixture = $this->createGeneratedFixture();

        $firmware = $fixture['firmware'];
        $revision = $fixture['revision'];
        $attempt = $fixture['attempt'];

        $job = $this->createJob(
            $firmware,
            $revision->getId(),
            FirmwareGenerationAttemptId::generate()->getValue(),
            $attempt->getSnapshotChecksum(),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $firmwareRepository->method('findById')->willReturn($firmware);

        $attemptRepository->expects(self::never())->method('findById');
        $storage->expects(self::never())->method('read');

        $provider = $this->createProvider(
            $firmwareRepository,
            $attemptRepository,
            $storage,
        );

        $this->expectException(DomainException::class);

        $provider->getSourceDirectory($job);
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testItRejectsAnOutdatedConfigurationRevision(): void
    {
        $fixture = $this->createGeneratedFixture();

        $firmware = $fixture['firmware'];
        $attempt = $fixture['attempt'];

        $job = $this->createJob(
            $firmware,
            Uuid::v4()->toRfc4122(),
            $fixture['attempt_id']->getValue(),
            $attempt->getSnapshotChecksum(),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $firmwareRepository->method('findById')->willReturn($firmware);

        $attemptRepository->expects(self::never())->method('findById');
        $storage->expects(self::never())->method('read');

        $provider = $this->createProvider(
            $firmwareRepository,
            $attemptRepository,
            $storage,
        );

        $this->expectException(DomainException::class);

        $provider->getSourceDirectory($job);
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testItRejectsAnOutdatedSnapshotChecksum(): void
    {
        $fixture = $this->createGeneratedFixture();

        $firmware = $fixture['firmware'];

        $job = $this->createJob(
            $firmware,
            $fixture['revision']->getId(),
            $fixture['attempt_id']->getValue(),
            str_repeat('a', 64),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $firmwareRepository->method('findById')->willReturn($firmware);

        $attemptRepository->expects(self::never())->method('findById');
        $storage->expects(self::never())->method('read');

        $provider = $this->createProvider(
            $firmwareRepository,
            $attemptRepository,
            $storage,
        );

        $this->expectException(DomainException::class);

        $provider->getSourceDirectory($job);
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testItRejectsDeletedFirmware(): void
    {
        $fixture = $this->createGeneratedFixture();

        $firmware = $fixture['firmware'];
        $firmware->markDeleted();

        $job = $this->createJob(
            $firmware,
            $fixture['revision']->getId(),
            $fixture['attempt_id']->getValue(),
            $fixture['attempt']->getSnapshotChecksum(),
        );

        $firmwareRepository = $this->createMock(FirmwareRepositoryInterface::class);
        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $firmwareRepository->method('findById')->willReturn($firmware);

        $attemptRepository->expects(self::never())->method('findById');
        $storage->expects(self::never())->method('read');

        $provider = $this->createProvider(
            $firmwareRepository,
            $attemptRepository,
            $storage,
        );

        $this->expectException(DomainException::class);

        $provider->getSourceDirectory($job);
    }
}
