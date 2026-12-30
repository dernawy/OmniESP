<?php

declare(strict_types=1);

namespace App\Tests\Modules\Firmware\Unit\Application\Service;

use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Enum\BuildArtifactType;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Firmware\Application\Contract\FirmwareBinaryArchiveStorageInterface;
use App\Modules\Firmware\Application\Service\FirmwareBinaryArchiveService;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Uid\Uuid;

final class FirmwareBinaryArchiveServiceTest extends TestCase
{
    public function testItArchivesOnlyBinariesBelongingToTheSelectedFirmwareBuildJobs(): void
    {
        $firmware = $this->createFirmware();

        $job = $this->createSuccessfulBuild(
            $firmware,
            static fn (string $jobId): array => [
                self::createArtifact($jobId, 'firmware.bin', 'firmware-content'),
                self::createArtifact($jobId, 'bootloader.bin', 'bootloader-content'),
            ],
        );

        $buildJobs = $this->createBuildJobRepository($firmware, [$job]);

        $buildStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $buildStorage->expects(self::once())
            ->method('listBinaryFiles')
            ->with($job->getId())
            ->willReturn([
                $job->getId() . '/bootloader.bin',
                $job->getId() . '/firmware.bin',
            ]);

        $buildStorage->expects(self::exactly(4))
            ->method('read')
            ->willReturnCallback(
                static fn (BuildArtifact $artifact): ?string => match ($artifact->fileName) {
                    'firmware.bin' => 'firmware-content',
                    'bootloader.bin' => 'bootloader-content',
                    default => null,
                },
            );

        $archiveStorage = $this->createMock(FirmwareBinaryArchiveStorageInterface::class);
        $this->configureSynchronousArchiveLock($archiveStorage);

        $archiveExistsChecks = 0;
        $archiveStorage->expects(self::exactly(2))
            ->method('hasArchive')
            ->with($firmware->getId())
            ->willReturnCallback(
                static function () use (&$archiveExistsChecks): bool {
                    ++$archiveExistsChecks;

                    return $archiveExistsChecks === 2;
                },
            );

        $archiveStorage->expects(self::once())
            ->method('store')
            ->with(
                $firmware->getId(),
                self::callback(
                    static function (iterable $entries) use ($job): bool {
                        $collected = iterator_to_array($entries, false);

                        self::assertCount(2, $collected);

                        self::assertSame(
                            [$job->getId(), $job->getId()],
                            array_column($collected, 'buildJobId'),
                        );

                        self::assertSame(
                            ['firmware.bin', 'bootloader.bin'],
                            array_column($collected, 'fileName'),
                        );

                        self::assertSame(
                            [true, false],
                            array_column($collected, 'latestSuccessful'),
                        );

                        return true;
                    },
                ),
            );

        $archiveStorage->expects(self::once())
            ->method('matches')
            ->with(
                $firmware->getId(),
                self::callback(
                    static function (iterable $entries): bool {
                        $collected = iterator_to_array($entries, false);

                        self::assertCount(2, $collected);

                        return true;
                    },
                ),
            )
            ->willReturn(true);

        $service = new FirmwareBinaryArchiveService(
            $buildJobs,
            $buildStorage,
            $archiveStorage,
        );

        self::assertTrue($service->archive($firmware));
    }

    public function testItSelectsTheNewestSuccessfulFirmwareBinary(): void
    {
        $firmware = $this->createFirmware();

        // The repository contract supplies jobs newest first.
        $newest = $this->createSuccessfulBuild(
            $firmware,
            static fn (string $jobId): array => [
                self::createArtifact($jobId, 'firmware.bin', 'newest-firmware'),
            ],
        );

        $older = $this->createSuccessfulBuild(
            $firmware,
            static fn (string $jobId): array => [
                self::createArtifact($jobId, 'firmware.bin', 'older-firmware'),
            ],
        );

        $jobs = [$newest, $older];
        $buildJobs = $this->createBuildJobRepository($firmware, $jobs);

        $buildStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $buildStorage->method('listBinaryFiles')
            ->willReturnCallback(
                static fn (string $jobId): array => [
                    $jobId . '/firmware.bin',
                ],
            );

        $buildStorage->method('read')
            ->willReturnCallback(
                static fn (BuildArtifact $artifact): ?string => match ($artifact->relativePath) {
                    $newest->getId() . '/firmware.bin' => 'newest-firmware',
                    $older->getId() . '/firmware.bin' => 'older-firmware',
                    default => null,
                },
            );

        $archiveStorage = $this->createMock(FirmwareBinaryArchiveStorageInterface::class);
        $this->configureSynchronousArchiveLock($archiveStorage);

        $archiveExistsChecks = 0;
        $archiveStorage->expects(self::exactly(2))
            ->method('hasArchive')
            ->willReturnCallback(
                static function () use (&$archiveExistsChecks): bool {
                    ++$archiveExistsChecks;

                    return $archiveExistsChecks === 2;
                },
            );

        $archiveStorage->expects(self::once())
            ->method('store')
            ->with(
                $firmware->getId(),
                self::callback(
                    static function (iterable $entries) use ($newest, $older): bool {
                        $collected = iterator_to_array($entries, false);

                        self::assertCount(2, $collected);

                        self::assertSame(
                            [$newest->getId(), $older->getId()],
                            array_column($collected, 'buildJobId'),
                        );

                        self::assertSame(
                            [true, false],
                            array_column($collected, 'latestSuccessful'),
                        );

                        return true;
                    },
                ),
            );

        $archiveStorage->expects(self::once())
            ->method('matches')
            ->willReturn(true);

        $service = new FirmwareBinaryArchiveService(
            $buildJobs,
            $buildStorage,
            $archiveStorage,
        );

        self::assertTrue($service->archive($firmware));
    }

    public function testItReturnsFalseWhenNoBinaryArtifactsExist(): void
    {
        $firmware = $this->createFirmware();
        $job = $this->createSuccessfulBuild(
            $firmware,
            static fn (string $jobId): array => [],
        );

        $buildJobs = $this->createBuildJobRepository($firmware, [$job]);

        $buildStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $buildStorage->expects(self::once())
            ->method('listBinaryFiles')
            ->with($job->getId())
            ->willReturn([]);

        $buildStorage->expects(self::never())->method('read');

        $archiveStorage = $this->createMock(FirmwareBinaryArchiveStorageInterface::class);
        $this->configureSynchronousArchiveLock($archiveStorage);
        $archiveStorage->expects(self::never())->method('store');
        $archiveStorage->expects(self::never())->method('matches');

        $service = new FirmwareBinaryArchiveService(
            $buildJobs,
            $buildStorage,
            $archiveStorage,
        );

        self::assertFalse($service->archive($firmware));
    }

    public function testItStopsWhenPhysicalBinaryInventoryDiffersFromRecordedMetadata(): void
    {
        $firmware = $this->createFirmware();

        $job = $this->createSuccessfulBuild(
            $firmware,
            static fn (string $jobId): array => [
                self::createArtifact($jobId, 'firmware.bin', 'firmware-content'),
            ],
        );

        $buildJobs = $this->createBuildJobRepository($firmware, [$job]);

        $buildStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $buildStorage->expects(self::once())
            ->method('listBinaryFiles')
            ->with($job->getId())
            ->willReturn([
                $job->getId() . '/firmware.bin',
                $job->getId() . '/unexpected.bin',
            ]);

        $buildStorage->expects(self::never())->method('read');

        $archiveStorage = $this->createMock(FirmwareBinaryArchiveStorageInterface::class);
        $this->configureSynchronousArchiveLock($archiveStorage);
        $archiveStorage->expects(self::never())->method('store');

        $service = new FirmwareBinaryArchiveService(
            $buildJobs,
            $buildStorage,
            $archiveStorage,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('do not match their recorded artifact metadata');

        $service->archive($firmware);
    }

    public function testItStopsWhenARecordedBinaryCannotBeRead(): void
    {
        $firmware = $this->createFirmware();

        $job = $this->createSuccessfulBuild($firmware, static fn (string $jobId): array => [self::createArtifact($jobId, 'firmware.bin', 'firmware-content'),],);

        $buildJobs = $this->createBuildJobRepository($firmware, [$job]);

        $buildStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $buildStorage->method('listBinaryFiles')->willReturn([$job->getId() . '/firmware.bin']);

        $buildStorage->expects(self::once())->method('read')->willReturn(null);

        $archiveStorage = $this->createMock(FirmwareBinaryArchiveStorageInterface::class);
        $this->configureSynchronousArchiveLock($archiveStorage);

        $archiveStorage->expects(self::once())->method('store')->willReturnCallback(static function (string $firmwareId, iterable $artifacts): void {

                foreach ($artifacts as $artifact) {
                    // Consuming the generator triggers the artifact read
                    // and its integrity validation.
                }
            },
        );

        $service = new FirmwareBinaryArchiveService($buildJobs, $buildStorage, $archiveStorage,);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is unavailable');

        $service->archive($firmware);
    }

    private function configureSynchronousArchiveLock(
        FirmwareBinaryArchiveStorageInterface $archiveStorage,
    ): void {
        $archiveStorage->expects(self::once())
            ->method('synchronized')
            ->willReturnCallback(
                static fn (
                    string $firmwareId,
                    callable $operation,
                ): mixed => $operation(),
            );
    }

    public function testItStopsWhenAnExistingArchiveDoesNotMatchCurrentBuildArtifacts(): void
    {
        $firmware = $this->createFirmware();

        $job = $this->createSuccessfulBuild(
            $firmware,
            static fn (string $jobId): array => [
                self::createArtifact($jobId, 'firmware.bin', 'firmware-content'),
            ],
        );

        $buildJobs = $this->createBuildJobRepository($firmware, [$job]);

        $buildStorage = $this->createMock(BuildArtifactStorageInterface::class);
        $buildStorage->method('listBinaryFiles')
            ->willReturn([$job->getId() . '/firmware.bin']);
        $buildStorage->method('read')
            ->willReturn('firmware-content');

        $archiveStorage = $this->createMock(FirmwareBinaryArchiveStorageInterface::class);
        $this->configureSynchronousArchiveLock($archiveStorage);
        $archiveStorage->expects(self::once())
            ->method('hasArchive')
            ->with($firmware->getId())
            ->willReturn(true);

        $archiveStorage->expects(self::once())
            ->method('matches')
            ->willReturn(false);

        $archiveStorage->expects(self::never())->method('store');

        $service = new FirmwareBinaryArchiveService(
            $buildJobs,
            $buildStorage,
            $archiveStorage,
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('does not match the current build artifacts');

        $service->archive($firmware);
    }

    /**
     * @param list<BuildJob> $jobs
     */
    private function createBuildJobRepository(
        Firmware $firmware,
        array $jobs,
    ): BuildJobRepositoryInterface {
        $repository = $this->createMock(BuildJobRepositoryInterface::class);

        $repository->method('countByProjectAndFirmware')
            ->with($firmware->getProjectId(), $firmware->getId())
            ->willReturn(count($jobs));

        $repository->method('findAllByProjectAndFirmware')
            ->with($firmware->getProjectId(), $firmware->getId(), 500)
            ->willReturn($jobs);

        return $repository;
    }

    public function testItSerializesPermanentArchiveRemoval(): void
    {
        $firmwareId = Uuid::v4()->toRfc4122();

        $archiveStorage = $this->createMock(
            FirmwareBinaryArchiveStorageInterface::class,
        );

        $archiveStorage->expects(self::once())
            ->method('synchronized')
            ->with($firmwareId, self::isType('callable'))
            ->willReturnCallback(
                static fn (
                    string $id,
                    callable $operation,
                ): mixed => $operation(),
            );

        $archiveStorage->expects(self::once())
            ->method('delete')
            ->with($firmwareId);

        $service = new FirmwareBinaryArchiveService(
            $this->createMock(BuildJobRepositoryInterface::class),
            $this->createMock(BuildArtifactStorageInterface::class),
            $archiveStorage,
        );

        $service->deleteArchive($firmwareId);
    }

    private function createFirmware(): Firmware
    {
        return Firmware::create(
            Uuid::v4()->toRfc4122(),
            Uuid::v4()->toRfc4122(),
            'Archive test',
            new FirmwareVersion('1.0.0'),
        );
    }

    /**
     * @param callable(string): list<BuildArtifact> $createArtifacts
     */
    private function createSuccessfulBuild(
        Firmware $firmware,
        callable $createArtifacts,
    ): BuildJob {
        $job = BuildJob::create(
            $firmware->getId(),
            $firmware->getProjectId(),
            new BuildTarget('ESP32', 'esp32dev'),
        );

        $artifacts = $createArtifacts($job->getId());

        $job->start();
        $job->succeed(BuildResult::success(100, artifacts: $artifacts));

        return $job;
    }

    private static function createArtifact(
        string $buildJobId,
        string $fileName,
        string $contents,
    ): BuildArtifact {
        return new BuildArtifact(
            BuildArtifactType::FIRMWARE_BINARY,
            $fileName,
            $buildJobId . '/' . $fileName,
            'application/octet-stream',
            strlen($contents),
            hash('sha256', $contents),
        );
    }
}
