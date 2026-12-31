<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Service;

use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use DomainException;

class BuildJobGenerationBindingValidator
{
    public function __construct(
        private readonly FirmwareRepositoryInterface $firmwareRepository,
        private readonly FirmwareGenerationAttemptRepositoryInterface $attemptRepository,
        private readonly FirmwareConfigurationRevisionRepositoryInterface $revisionRepository,
    ) {
    }

    /**
     * @throws \JsonException
     */
    public function validate(BuildJob $job): void
    {
        $revisionId = $job->getConfigurationRevisionId();
        $attemptId = $job->getGenerationAttemptId();
        $snapshotChecksum = $job->getGenerationSnapshotChecksum();

        if ($revisionId === null || $attemptId === null || $snapshotChecksum === null) {
            throw new DomainException('Build job is not bound to an immutable firmware configuration revision and generation attempt.',);
        }

        $firmware = $this->firmwareRepository->findById($job->getFirmwareId());

        if (!$firmware instanceof Firmware) {
            throw new DomainException('The firmware associated with this build job no longer exists.');
        }

        if ($firmware->isDeleted()) {
            throw new DomainException('A build cannot run for deleted firmware.');
        }

        if ($firmware->getStatus() !== FirmwareStatus::GENERATED) {
            throw new DomainException('The firmware is no longer in the generated state required for compilation.');
        }

        $currentAttemptId = $firmware->getGenerationAttemptId();

        if ($currentAttemptId === null || $currentAttemptId->getValue() !== $attemptId) {
            throw new DomainException('Build job refers to an outdated firmware generation attempt.');
        }

        if ($firmware->getCurrentConfigurationRevisionId() !== $revisionId) {
            throw new DomainException('Build job refers to a configuration revision that is no longer selected.');
        }

        $attempt = $this->attemptRepository->findById($attemptId);

        if (!$attempt instanceof FirmwareGenerationAttempt) {
            throw new DomainException('The firmware generation attempt associated with this build job does not exist.');
        }

        $this->validateAttemptBinding($job, $firmware, $attempt, $revisionId, $snapshotChecksum);

        $revision = $this->revisionRepository->findById($revisionId);

        if (!$revision instanceof FirmwareConfigurationRevision) {
            throw new DomainException('The firmware configuration revision associated with this build job does not exist.');
        }

        if ($revision->getFirmwareId() !== $firmware->getId()) {
            throw new DomainException('The build job configuration revision belongs to another firmware.');
        }

        if (!$revision->verifyIntegrity()) {
            throw new DomainException('The firmware configuration revision failed its integrity check.');
        }

        $this->assertTargetMatchesConfiguration($job, $revision->getConfiguration(),);

        $this->validateSnapshots($firmware, $attempt, $snapshotChecksum);
        $this->validateSourceManifests($firmware, $attempt);
    }

    private function validateAttemptBinding(BuildJob $job, Firmware $firmware, FirmwareGenerationAttempt $attempt, string $revisionId, string $snapshotChecksum,): void {

        if ($attempt->getFirmwareId() !== $firmware->getId() || $attempt->getFirmwareId() !== $job->getFirmwareId()) {
            throw new DomainException('The generation attempt belongs to a different firmware.');
        }

        if ($attempt->getConfigurationRevisionId() !== $revisionId) {
            throw new DomainException('The generation attempt does not use the configuration revision bound to this build job.');
        }

        if ($attempt->getStatus() !== FirmwareGenerationAttemptStatus::GENERATED) {
            throw new DomainException('The generation attempt has not completed successfully.');
        }

        if (!hash_equals($snapshotChecksum, $attempt->getSnapshotChecksum())) {
            throw new DomainException('The generation attempt snapshot does not match the build job snapshot.');
        }

        if ($firmware->getGenerationSnapshotChecksum() === null || !hash_equals($snapshotChecksum, $firmware->getGenerationSnapshotChecksum())) {
            throw new DomainException('The firmware snapshot does not match the snapshot bound to this build job.');
        }
    }

    private function validateSnapshots(Firmware $firmware, FirmwareGenerationAttempt $attempt, string $expectedChecksum,): void {

        $attemptSnapshot = $attempt->getSnapshot();
        $firmwareSnapshot = $firmware->getGenerationSnapshot();

        if (!$firmwareSnapshot instanceof FirmwareGenerationSnapshot) {
            throw new DomainException('The generated firmware has no persisted generation snapshot.');
        }

        if (!hash_equals($expectedChecksum, $attemptSnapshot->getChecksum()) || !hash_equals($expectedChecksum, $firmwareSnapshot->getChecksum()) || !$attemptSnapshot->hasSameContent($firmwareSnapshot)) {
            throw new DomainException('The firmware and generation attempt snapshots do not match the build job.');
        }
    }

    /**
     * @throws \JsonException
     */
    private function validateSourceManifests(Firmware $firmware, FirmwareGenerationAttempt $attempt,): void {

        // getSourceFiles() verifies the persisted attempt manifest when the
        // attempt is in GENERATED state.
        $attemptFiles = $attempt->getSourceFiles();
        $firmwareFiles = $firmware->getSourceFiles();

        if ($attemptFiles === [] || $firmwareFiles === []) {
            throw new DomainException('The generated firmware source manifest is empty.');
        }

        $attemptManifest = $this->canonicalManifest($attemptFiles);
        $firmwareManifest = $this->canonicalManifest($firmwareFiles);

        if ($attemptManifest !== $firmwareManifest) {
            throw new DomainException('The firmware source manifest does not match the generated attempt.');
        }

        $firmwareManifestChecksum = $firmware->getManifestChecksum();

        if ($firmwareManifestChecksum === null || !hash_equals($firmwareManifestChecksum, hash('sha256', $firmwareManifest))) {
            throw new DomainException('The firmware source manifest failed its integrity check.');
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

            if (!$file instanceof FirmwareSourceFileMetadata) {
                throw new DomainException('The generated source manifest contains invalid file metadata.');
            }

            $indexed[$file->getPath()] = $file->toArray();
        }

        ksort($indexed, SORT_STRING);

        return json_encode(array_values($indexed), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,);
    }

    private function assertTargetMatchesConfiguration(BuildJob $job, FirmwareGenerationConfiguration $configuration,): void {

        $target = $job->getTarget();
        $expectedEnvironment = $configuration->options['build_environment'] ?? 'esp32';

        if (strtoupper($configuration->platformCode) !== $target->platformCode || !is_string($expectedEnvironment) || preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D', $expectedEnvironment) !== 1 || $expectedEnvironment !== $target->environment) {
            throw new DomainException('The build target does not match the immutable firmware generation configuration.',);
        }
    }
}
