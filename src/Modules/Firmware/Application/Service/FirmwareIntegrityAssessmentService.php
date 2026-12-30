<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Firmware\Application\DTO\FirmwareIntegrityAssessment;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use Throwable;

final readonly class FirmwareIntegrityAssessmentService
{
    public function __construct(
        private FirmwareGenerationAttemptRepositoryInterface $attempts,
        private FirmwareConfigurationRevisionRepositoryInterface $revisions,
    ) {
    }

    public function assess(Firmware $firmware): FirmwareIntegrityAssessment
    {
        $reasons = [];

        $attemptId = $firmware->getGenerationAttemptId()?->getValue();
        $revisionId = $firmware->getCurrentConfigurationRevisionId();

        $hasGenerationHistory =
            $firmware->getStatus() === FirmwareStatus::GENERATED
            || $attemptId !== null
            || $revisionId !== null
            || $firmware->getGenerationSnapshotChecksum() !== null
            || $firmware->getManifestChecksum() !== null
            || $firmware->getSourceFiles() !== [];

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
            return FirmwareIntegrityAssessment::corrupted($reasons);
        }

        $attempt = $this->attempts->findById($attemptId);

        if ($attempt === null) {
            $reasons[] = 'The referenced firmware generation attempt does not exist.';

            return FirmwareIntegrityAssessment::corrupted($reasons);
        }

        $revision = $this->revisions->findById($revisionId);

        if ($revision === null) {
            $reasons[] = 'The referenced firmware configuration revision does not exist.';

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

            if (
                $firmware->getGenerationSnapshotChecksum() === null
                || !hash_equals(
                    $firmware->getGenerationSnapshotChecksum(),
                    $snapshot->getChecksum(),
                )
            ) {
                $reasons[] = 'The firmware and generation attempt snapshots do not match.';
            }

            $firmwareSnapshot = $firmware->getGenerationSnapshot();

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

            $this->verifyGeneratedSourceManifest($firmware, $attempt, $reasons);
        }

        return $reasons === []
            ? FirmwareIntegrityAssessment::valid()
            : FirmwareIntegrityAssessment::corrupted($reasons);
    }

    /**
     * @param list<string> $reasons
     */
    private function verifyGeneratedSourceManifest(
        Firmware $firmware,
        \App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt $attempt,
        array &$reasons,
    ): void {
        try {
            $firmwareFiles = $firmware->getSourceFiles();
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
     */
    private function canonicalManifest(array $files): string
    {
        $indexed = [];

        foreach ($files as $file) {
            $indexed[$file->getPath()] = $file->toArray();
        }

        ksort($indexed, SORT_STRING);

        return json_encode(
            array_values($indexed),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
