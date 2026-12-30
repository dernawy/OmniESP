<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Firmware\Application\DTO\FirmwareIntegrityAssessment;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use Throwable;

final readonly class FirmwareIntegrityAssessmentService
{
    private const MAX_BUILD_JOBS = 500;

    public function __construct(
        private FirmwareGenerationAttemptRepositoryInterface $attempts,
        private FirmwareConfigurationRevisionRepositoryInterface $revisions,
        private BuildJobRepositoryInterface $buildJobs,
    ) {
    }

    public function assess(Firmware $firmware): FirmwareIntegrityAssessment
    {
        $reasons = [];

        try {
            $firmwareFiles = $firmware->getSourceFiles();
        } catch (Throwable) {
            return FirmwareIntegrityAssessment::corrupted([
                'The persisted firmware source metadata is invalid.',
            ]);
        }

        $attemptId = $firmware->getGenerationAttemptId()?->getValue();
        $revisionId = $firmware->getCurrentConfigurationRevisionId();

        $hasGenerationHistory =
            $firmware->getStatus() === FirmwareStatus::GENERATED
            || $attemptId !== null
            || $revisionId !== null
            || $firmware->getGenerationSnapshotChecksum() !== null
            || $firmware->getManifestChecksum() !== null
            || $firmwareFiles !== [];

        if (!$hasGenerationHistory) {
            return FirmwareIntegrityAssessment::valid();
        }

        if ($attemptId === null) {
            $reasons[] = 'The firmware has no persisted generation attempt identifier.';
        }

        if ($revisionId === null) {
            $reasons[] = 'The firmware has no persisted configuration revision identifier.';
        }

        if ($attemptId === null || $revisionId === null) {
            $this->assessSuccessfulBuilds($firmware, $reasons);

            return FirmwareIntegrityAssessment::corrupted($reasons);
        }

        $attempt = $this->attempts->findById($attemptId);
        $revision = $this->revisions->findById($revisionId);

        if ($attempt === null) {
            $reasons[] = 'The referenced firmware generation attempt does not exist.';
        }

        if ($revision === null) {
            $reasons[] = 'The referenced firmware configuration revision does not exist.';
        }

        if ($attempt === null || $revision === null) {
            $this->assessSuccessfulBuilds($firmware, $reasons);

            return FirmwareIntegrityAssessment::corrupted($reasons);
        }

        if ($attempt->getFirmwareId() !== $firmware->getId()) {
            $reasons[] = 'The generation attempt belongs to another firmware.';
        }

        if ($revision->getFirmwareId() !== $firmware->getId()) {
            $reasons[] = 'The configuration revision belongs to another firmware.';
        }

        if ($attempt->getConfigurationRevisionId() !== $revision->getId()) {
            $reasons[] = 'The generation attempt references a different configuration revision.';
        }

        if (!$revision->verifyIntegrity()) {
            $reasons[] = 'The configuration revision failed its integrity check.';
        }

        try {
            $snapshot = $attempt->getSnapshot();
            $firmwareSnapshot = $firmware->getGenerationSnapshot();

            if (
                $firmware->getGenerationSnapshotChecksum() === null
                || !hash_equals(
                    $firmware->getGenerationSnapshotChecksum(),
                    $snapshot->getChecksum(),
                )
            ) {
                $reasons[] = 'The firmware and generation attempt snapshot checksums do not match.';
            }

            if (
                $firmwareSnapshot === null
                || !hash_equals(
                    $snapshot->getChecksum(),
                    $firmwareSnapshot->getChecksum(),
                )
            ) {
                $reasons[] = 'The firmware generation snapshot is missing or inconsistent.';
            }
        } catch (Throwable) {
            $reasons[] = 'The persisted generation snapshot failed its integrity check.';
        }

        try {
            $configuration = $firmware->getGenerationConfiguration();

            if (
                $configuration === null
                || $configuration->toArray() !== $revision->getConfigurationData()
            ) {
                $reasons[] = 'The firmware configuration does not match its immutable revision.';
            }
        } catch (Throwable) {
            $reasons[] = 'The persisted firmware configuration could not be verified.';
        }

        if ($firmware->getStatus() === FirmwareStatus::GENERATED) {
            if ($attempt->getStatus() !== FirmwareGenerationAttemptStatus::GENERATED) {
                $reasons[] = 'The firmware is marked generated but its generation attempt is not successful.';
            }

            $this->verifyGeneratedSourceManifest(
                $firmware,
                $attempt,
                $firmwareFiles,
                $reasons,
            );
        }

        $this->assessSuccessfulBuilds($firmware, $reasons);

        return $reasons === []
            ? FirmwareIntegrityAssessment::valid()
            : FirmwareIntegrityAssessment::corrupted($reasons);
    }

    /**
     * Validate the immutable generation bindings of every successful build.
     *
     * @param list<string> $reasons
     */
    private function assessSuccessfulBuilds(
        Firmware $firmware,
        array &$reasons,
    ): void {
        $projectId = $firmware->getProjectId();
        $firmwareId = $firmware->getId();

        try {
            $total = $this->buildJobs->countByProjectAndFirmware(
                $projectId,
                $firmwareId,
            );

            if ($total > self::MAX_BUILD_JOBS) {
                $reasons[] = 'The firmware has too many BuildJobs to verify its complete build history.';

                return;
            }

            $jobs = $this->buildJobs->findAllByProjectAndFirmware(
                $projectId,
                $firmwareId,
                self::MAX_BUILD_JOBS,
            );

            if (count($jobs) !== $total) {
                $reasons[] = 'The complete firmware BuildJob history could not be retrieved.';

                return;
            }
        } catch (Throwable) {
            $reasons[] = 'The firmware BuildJob history could not be verified.';

            return;
        }

        /** @var array<string, FirmwareGenerationAttempt|null> $attemptCache */
        $attemptCache = [];

        /** @var array<string, FirmwareConfigurationRevision|null> $revisionCache */
        $revisionCache = [];

        $successfulBuildCount = 0;

        foreach ($jobs as $job) {
            if (
                !$job instanceof BuildJob
                || $job->getProjectId() !== $projectId
                || $job->getFirmwareId() !== $firmwareId
            ) {
                $reasons[] = 'The BuildJob history contains an invalid project or firmware association.';

                continue;
            }

            if ($job->getStatus() !== BuildStatus::SUCCEEDED) {
                continue;
            }

            ++$successfulBuildCount;

            $attemptId = $job->getGenerationAttemptId();
            $revisionId = $job->getConfigurationRevisionId();
            $snapshotChecksum = $job->getGenerationSnapshotChecksum();

            if (
                $attemptId === null
                || $revisionId === null
                || $snapshotChecksum === null
            ) {
                $reasons[] = sprintf(
                    'Successful BuildJob "%s" has no complete immutable generation binding.',
                    $job->getId(),
                );

                continue;
            }

            if (!isset($attemptCache[$attemptId])) {
                try {
                    $attemptCache[$attemptId] = $this->attempts->findById($attemptId);
                } catch (Throwable) {
                    $attemptCache[$attemptId] = null;
                }
            }

            if (!isset($revisionCache[$revisionId])) {
                try {
                    $revisionCache[$revisionId] = $this->revisions->findById($revisionId);
                } catch (Throwable) {
                    $revisionCache[$revisionId] = null;
                }
            }

            $attempt = $attemptCache[$attemptId];
            $revision = $revisionCache[$revisionId];

            if ($attempt === null) {
                $reasons[] = sprintf(
                    'Successful BuildJob "%s" references a missing generation attempt.',
                    $job->getId(),
                );

                continue;
            }

            if ($revision === null) {
                $reasons[] = sprintf(
                    'Successful BuildJob "%s" references a missing configuration revision.',
                    $job->getId(),
                );

                continue;
            }

            if (
                $attempt->getFirmwareId() !== $firmwareId
                || $revision->getFirmwareId() !== $firmwareId
            ) {
                $reasons[] = sprintf(
                    'Successful BuildJob "%s" references generation data belonging to another firmware.',
                    $job->getId(),
                );

                continue;
            }

            if ($attempt->getConfigurationRevisionId() !== $revisionId) {
                $reasons[] = sprintf(
                    'Successful BuildJob "%s" references a revision different from its generation attempt.',
                    $job->getId(),
                );
            }

            if ($attempt->getStatus() !== FirmwareGenerationAttemptStatus::GENERATED) {
                $reasons[] = sprintf(
                    'Successful BuildJob "%s" references a generation attempt that did not complete successfully.',
                    $job->getId(),
                );
            }

            if (!$revision->verifyIntegrity()) {
                $reasons[] = sprintf(
                    'Successful BuildJob "%s" references a configuration revision that failed its integrity check.',
                    $job->getId(),
                );
            }

            try {
                if (!hash_equals(
                    $attempt->getSnapshotChecksum(),
                    $snapshotChecksum,
                )) {
                    $reasons[] = sprintf(
                        'Successful BuildJob "%s" has a snapshot checksum that does not match its generation attempt.',
                        $job->getId(),
                    );
                }
            } catch (Throwable) {
                $reasons[] = sprintf(
                    'Successful BuildJob "%s" references an invalid generation snapshot.',
                    $job->getId(),
                );
            }

            try {
                $result = $job->getResult();

                if ($result === null || !$result->successful) {
                    $reasons[] = sprintf(
                        'Successful BuildJob "%s" has no successful persisted build result.',
                        $job->getId(),
                    );

                    continue;
                }

                $hasFirmwareBinary = false;

                foreach ($result->getArtifacts() as $artifact) {
                    if (strtolower($artifact->fileName) === 'firmware.bin') {
                        $hasFirmwareBinary = true;
                        break;
                    }
                }

                if (!$hasFirmwareBinary) {
                    $reasons[] = sprintf(
                        'Successful BuildJob "%s" has no recorded firmware.bin artifact.',
                        $job->getId(),
                    );
                }
            } catch (Throwable) {
                $reasons[] = sprintf(
                    'Successful BuildJob "%s" has invalid persisted artifact metadata.',
                    $job->getId(),
                );
            }
        }

        if (
            $firmware->getStatus() === FirmwareStatus::GENERATED
            && $successfulBuildCount === 0
        ) {
            $reasons[] = 'The firmware is marked generated but has no successful BuildJob.';
        }
    }

    /**
     * @param list<FirmwareSourceFileMetadata> $firmwareFiles
     * @param list<string> $reasons
     */
    private function verifyGeneratedSourceManifest(
        Firmware $firmware,
        FirmwareGenerationAttempt $attempt,
        array $firmwareFiles,
        array &$reasons,
    ): void {
        try {
            $attemptFiles = $attempt->getSourceFiles();

            if ($firmwareFiles === [] || $attemptFiles === []) {
                $reasons[] = 'The generated source manifest is empty.';

                return;
            }

            $firmwareManifest = $this->canonicalManifest($firmwareFiles);
            $attemptManifest = $this->canonicalManifest($attemptFiles);

            if (!hash_equals(
                $firmware->getManifestChecksum() ?? '',
                hash('sha256', $firmwareManifest),
            )) {
                $reasons[] = 'The firmware source manifest checksum is invalid.';
            }

            if (!hash_equals(
                $attempt->getManifestChecksum() ?? '',
                hash('sha256', $attemptManifest),
            )) {
                $reasons[] = 'The generation attempt source manifest checksum is invalid.';
            }

            if ($firmwareManifest !== $attemptManifest) {
                $reasons[] = 'The firmware and generation attempt source manifests differ.';
            }
        } catch (Throwable) {
            $reasons[] = 'The generated source manifest could not be verified.';
        }
    }

    /**
     * @param list<FirmwareSourceFileMetadata> $files
     * @throws \JsonException
     */
    private function canonicalManifest(array $files): string
    {
        $indexed = [];

        foreach ($files as $file) {
            $path = $file->getPath();

            if (isset($indexed[$path])) {
                throw new \DomainException('The source manifest contains duplicate paths.');
            }

            $indexed[$path] = $file->toArray();
        }

        ksort($indexed, SORT_STRING);

        return json_encode(
            array_values($indexed),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
