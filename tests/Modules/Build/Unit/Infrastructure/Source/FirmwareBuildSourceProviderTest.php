<?php

declare(strict_types=1);

namespace App\Tests\Modules\Build\Unit\Infrastructure\Source;

use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Build\Infrastructure\Source\FirmwareBuildSourceProvider;
use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use DomainException;
use PHPUnit\Framework\TestCase;
use Random\RandomException;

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
     *     attempt: FirmwareGenerationAttempt,
     *     attempt_id: FirmwareGenerationAttemptId,
     *     metadata: FirmwareSourceFileMetadata,
     *     contents: string
     * }
     * @throws \JsonException
     */
    private function createGeneratedAttempt(
        string $firmwareId,
        string $revisionId,
    ): array {
        $attemptId = FirmwareGenerationAttemptId::generate();

        $attempt = FirmwareGenerationAttempt::create(
            $firmwareId,
            $revisionId,
            new FirmwareGenerationSnapshot([
                'project_id' => 'test-project',
            ]),
            $attemptId,
        );

        $attempt->start();

        $contents = "[env:esp32dev]\n";

        $metadata = FirmwareSourceFileMetadata::fromSourceFile(
            new FirmwareSourceFile('platformio.ini', $contents),
        );

        $attempt->complete([$metadata]);

        return [
            'attempt' => $attempt,
            'attempt_id' => $attemptId,
            'metadata' => $metadata,
            'contents' => $contents,
        ];
    }

    private function createJob(
        string $firmwareId,
        string $revisionId,
        ?string $attemptId = null,
        ?string $snapshotChecksum = null,
    ): BuildJob {
        return BuildJob::create(
            $firmwareId,
            '22222222-2222-4222-8222-222222222222',
            new BuildTarget('ESP32', 'esp32dev'),
            null,
            $revisionId,
            $attemptId,
            $snapshotChecksum,
        );
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testItMaterializesTheExactGenerationAttemptCapturedByTheBuildJob(): void
    {
        $firmwareId = '11111111-1111-4111-8111-111111111111';
        $revisionId = '33333333-3333-4333-8333-333333333333';

        $fixture = $this->createGeneratedAttempt($firmwareId, $revisionId);
        $attempt = $fixture['attempt'];
        $attemptId = $fixture['attempt_id']->getValue();

        $job = $this->createJob(
            $firmwareId,
            $revisionId,
            $attemptId,
            $attempt->getSnapshotChecksum(),
        );

        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $attemptRepository
            ->expects(self::once())
            ->method('findById')
            ->with($attemptId)
            ->willReturn($attempt);

        $storage
            ->expects(self::once())
            ->method('read')
            ->with($firmwareId, $attemptId, 'platformio.ini')
            ->willReturn($fixture['contents']);

        $provider = new FirmwareBuildSourceProvider(
            $attemptRepository,
            $storage,
            $this->sourceRoot,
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

        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $attemptRepository->expects(self::never())->method('findById');
        $storage->expects(self::never())->method('read');

        $provider = new FirmwareBuildSourceProvider(
            $attemptRepository,
            $storage,
            $this->sourceRoot,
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
        $jobFirmwareId = '11111111-1111-4111-8111-111111111111';
        $attemptFirmwareId = '44444444-4444-4444-8444-444444444444';
        $revisionId = '33333333-3333-4333-8333-333333333333';

        $fixture = $this->createGeneratedAttempt($attemptFirmwareId, $revisionId);
        $attempt = $fixture['attempt'];
        $attemptId = $fixture['attempt_id']->getValue();

        $job = $this->createJob(
            $jobFirmwareId,
            $revisionId,
            $attemptId,
            $attempt->getSnapshotChecksum(),
        );

        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $attemptRepository
            ->expects(self::once())
            ->method('findById')
            ->with($attemptId)
            ->willReturn($attempt);

        $storage->expects(self::never())->method('read');

        $provider = new FirmwareBuildSourceProvider(
            $attemptRepository,
            $storage,
            $this->sourceRoot,
        );

        $this->expectException(DomainException::class);

        $provider->getSourceDirectory($job);
    }

    /**
     * @throws RandomException
     * @throws \JsonException
     */
    public function testItRejectsAnAttemptWithADifferentSnapshotChecksum(): void
    {
        $firmwareId = '11111111-1111-4111-8111-111111111111';
        $revisionId = '33333333-3333-4333-8333-333333333333';

        $fixture = $this->createGeneratedAttempt($firmwareId, $revisionId);
        $attempt = $fixture['attempt'];
        $attemptId = $fixture['attempt_id']->getValue();

        $job = $this->createJob(
            $firmwareId,
            $revisionId,
            $attemptId,
            str_repeat('a', 64),
        );

        $attemptRepository = $this->createMock(FirmwareGenerationAttemptRepositoryInterface::class);
        $storage = $this->createMock(FirmwareArtifactStorageInterface::class);

        $attemptRepository
            ->expects(self::once())
            ->method('findById')
            ->with($attemptId)
            ->willReturn($attempt);

        $storage->expects(self::never())->method('read');

        $provider = new FirmwareBuildSourceProvider(
            $attemptRepository,
            $storage,
            $this->sourceRoot,
        );

        $this->expectException(DomainException::class);

        $provider->getSourceDirectory($job);
    }
}
