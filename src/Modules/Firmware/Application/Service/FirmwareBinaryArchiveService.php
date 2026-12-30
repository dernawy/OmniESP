<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Build\Application\Contract\BuildArtifactStorageInterface;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildArtifact;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use App\Modules\Firmware\Application\Contract\FirmwareBinaryArchiveStorageInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use DomainException;
use RuntimeException;

final readonly class FirmwareBinaryArchiveService
{
    private const MAX_BUILD_JOBS = 500;
    private const MAX_BINARY_FILES = 1000;
    private const MAX_BINARY_FILE_BYTES = 25 * 1024 * 1024;
    private const MAX_TOTAL_BINARY_BYTES = 100 * 1024 * 1024;

    public function __construct(
        private BuildJobRepositoryInterface $buildJobs,
        private BuildArtifactStorageInterface $buildStorage,
        private FirmwareBinaryArchiveStorageInterface $archiveStorage,
    ) {
    }

    /**
     * Archives every recorded .bin artifact belonging to this firmware.
     *
     * Returns false when no eligible binary artifacts exist.
     *
     * @throws DomainException When complete BuildJob history cannot be retrieved.
     * @throws RuntimeException When a binary cannot be verified or archived.
     */
    public function archive(Firmware $firmware): bool
    {
        return $this->archiveStorage->synchronized(
            $firmware->getId(),
            fn (): bool => $this->archiveWhileLocked($firmware),
        );
    }

    private function archiveWhileLocked(Firmware $firmware): bool
    {
        $projectId = $firmware->getProjectId();
        $firmwareId = $firmware->getId();

        $totalJobs = $this->buildJobs->countByProjectAndFirmware(
            $projectId,
            $firmwareId,
        );

        if ($totalJobs > self::MAX_BUILD_JOBS) {
            throw new DomainException(
                'The firmware has more than 500 build records. Its complete binary archive cannot be safely created yet.',
            );
        }

        $jobs = $this->buildJobs->findAllByProjectAndFirmware(
            $projectId,
            $firmwareId,
            self::MAX_BUILD_JOBS,
        );

        if (count($jobs) !== $totalJobs) {
            throw new DomainException(
                'The complete firmware build history could not be retrieved. Deletion must be stopped.',
            );
        }

        foreach ($jobs as $job) {
            if (
                !$job instanceof BuildJob
                || $job->getProjectId() !== $projectId
                || $job->getFirmwareId() !== $firmwareId
            ) {
                throw new DomainException(
                    'The retrieved build history contains an invalid firmware association.',
                );
            }
        }

        // Build history is ordered newest first.
        $latestBinaryKey = null;
        $binaryCount = 0;
        $totalBinaryBytes = 0;

        foreach ($jobs as $job) {
            $result = $job->getResult();

            if (
                $latestBinaryKey === null
                && $job->getStatus() === BuildStatus::SUCCEEDED
                && $result instanceof BuildResult
                && $result->successful
            ) {
                foreach ($result->getArtifacts() as $artifact) {
                    if (
                        $artifact instanceof BuildArtifact
                        && strtolower($artifact->fileName) === 'firmware.bin'
                    ) {
                        $latestBinaryKey = $job->getId()
                            . ':'
                            . str_replace('\\', '/', $artifact->relativePath);

                        break;
                    }
                }
            }

            $recordedBinaryPaths = [];

            if ($result instanceof BuildResult) {
                foreach ($result->getArtifacts() as $artifact) {
                    if (!$artifact instanceof BuildArtifact) {
                        throw new RuntimeException(
                            'A build contains invalid artifact metadata. The archive was not created.',
                        );
                    }

                    if (
                        strtolower(pathinfo($artifact->fileName, PATHINFO_EXTENSION))
                        !== 'bin'
                    ) {
                        continue;
                    }

                    ++$binaryCount;

                    if ($binaryCount > self::MAX_BINARY_FILES) {
                        throw new RuntimeException(
                            'The firmware has more than 1,000 binary artifacts. Deletion was stopped to protect archive processing.',
                        );
                    }

                    if (
                        $artifact->sizeBytes < 0
                        || $artifact->sizeBytes > self::MAX_BINARY_FILE_BYTES
                    ) {
                        throw new RuntimeException(
                            sprintf(
                                'Binary artifact "%s" exceeds the 25 MB per-file archive limit.',
                                $artifact->fileName,
                            ),
                        );
                    }

                    if (
                        $artifact->sizeBytes
                        > self::MAX_TOTAL_BINARY_BYTES - $totalBinaryBytes
                    ) {
                        throw new RuntimeException(
                            'The firmware binary artifacts exceed the 100 MB total archive limit.',
                        );
                    }

                    $totalBinaryBytes += $artifact->sizeBytes;

                    $expectedRelativePath = $job->getId()
                        . '/'
                        . $artifact->fileName;

                    $actualRelativePath = str_replace(
                        '\\',
                        '/',
                        $artifact->relativePath,
                    );

                    if ($actualRelativePath !== $expectedRelativePath) {
                        throw new RuntimeException(
                            'A binary artifact references a different build directory. The archive was not created.',
                        );
                    }

                    $recordedBinaryPaths[] = $actualRelativePath;
                }
            }

            // Ensure every physical .bin is represented by recorded metadata.
            $physicalBinaryPaths = $this->buildStorage->listBinaryFiles(
                $job->getId(),
            );

            sort($recordedBinaryPaths, SORT_STRING);
            sort($physicalBinaryPaths, SORT_STRING);

            if ($recordedBinaryPaths !== $physicalBinaryPaths) {
                throw new RuntimeException(
                    sprintf(
                        'The physical binary files for build "%s" do not match their recorded artifact metadata. Deletion must be stopped.',
                        $job->getId(),
                    ),
                );
            }
        }

        if ($binaryCount === 0) {
            return false;
        }

        if ($this->archiveStorage->hasArchive($firmwareId)) {
            if (!$this->archiveStorage->matches(
                $firmwareId,
                $this->iterateArchiveEntries($jobs, $latestBinaryKey),
            )) {
                throw new RuntimeException(
                    'An existing firmware binary archive does not match the current build artifacts. The archive was preserved and deletion must be stopped.',
                );
            }

            return true;
        }

        $this->archiveStorage->store(
            $firmwareId,
            $this->iterateArchiveEntries($jobs, $latestBinaryKey),
        );

        if (
            !$this->archiveStorage->hasArchive($firmwareId)
            || !$this->archiveStorage->matches(
                $firmwareId,
                $this->iterateArchiveEntries($jobs, $latestBinaryKey),
            )
        ) {
            throw new RuntimeException(
                'The completed firmware binary archive could not be fully verified.',
            );
        }

        return true;
    }

    /**
     * Supplies one verified binary at a time.
     *
     * A new generator must be created for every archive-storage pass.
     *
     * @param list<BuildJob> $jobs
     * @return \Generator<array{
     *     buildJobId: string,
     *     fileName: string,
     *     contents: string,
     *     sizeBytes: int,
     *     sha256: string,
     *     latestSuccessful: bool
     * }>
     */
    private function iterateArchiveEntries(array $jobs, ?string $latestBinaryKey,): \Generator {

        foreach ($jobs as $job) {

            $result = $job->getResult();

            if (!$result instanceof BuildResult) {
                continue;
            }

            foreach ($result->getArtifacts() as $artifact) {

                if (!$artifact instanceof BuildArtifact) {
                    throw new RuntimeException('A build contains invalid artifact metadata. The archive was not created.',);
                }

                if (strtolower(pathinfo($artifact->fileName, PATHINFO_EXTENSION)) !== 'bin') {
                    continue;
                }

                if ($artifact->sizeBytes < 0 || $artifact->sizeBytes > self::MAX_BINARY_FILE_BYTES) {
                    throw new RuntimeException(sprintf('Binary artifact "%s" exceeds the per-file archive limit.', $artifact->fileName,),);
                }

                $expectedRelativePath = $job->getId() . '/' . $artifact->fileName;

                $actualRelativePath = str_replace('\\', '/', $artifact->relativePath,);

                if ($actualRelativePath !== $expectedRelativePath) {
                    throw new RuntimeException('A binary artifact references a different build directory. The archive was not created.',);
                }

                $contents = $this->buildStorage->read($artifact);

                if ($contents === null) {
                    throw new RuntimeException(sprintf('Binary artifact "%s" from build "%s" is unavailable. Deletion must be stopped.', $artifact->fileName, $job->getId(),),);
                }

                if (strlen($contents) !== $artifact->sizeBytes || !hash_equals(strtolower($artifact->sha256), hash('sha256', $contents),)) {
                    throw new RuntimeException(sprintf('Binary artifact "%s" from build "%s" failed integrity verification.', $artifact->fileName, $job->getId(),),);
                }

                $key = $job->getId() . ':' . $actualRelativePath;

                yield [
                    'buildJobId' => $job->getId(),
                    'fileName' => $artifact->fileName,
                    'contents' => $contents,
                    'sizeBytes' => $artifact->sizeBytes,
                    'sha256' => strtolower($artifact->sha256),
                    'latestSuccessful' => ($latestBinaryKey !== null && $latestBinaryKey === $key),
                ];

                // The generator releases this entry when iteration advances.
                unset($contents);
            }
        }
    }

    public function hasArchive(string $firmwareId): bool
    {
        return $this->archiveStorage->hasArchive($firmwareId);
    }

    public function readLatestBinary(string $firmwareId): ?string
    {
        return $this->archiveStorage->readLatestBinary($firmwareId);
    }

    public function readZip(string $firmwareId): ?string
    {
        return $this->archiveStorage->readZip($firmwareId);
    }

    public function getZipFilePath(string $firmwareId): ?string
    {
        return $this->archiveStorage->getZipFilePath($firmwareId);
    }

    public function deleteArchive(string $firmwareId): void
    {
        $this->archiveStorage->synchronized(
            $firmwareId,
            function () use ($firmwareId): void {
                $this->archiveStorage->delete($firmwareId);
            },
        );
    }
}
