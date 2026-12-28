<?php

declare(strict_types=1);

namespace App\Modules\Build\Application\Service;

use App\Modules\Build\Application\Contract\BuildJobDispatcherInterface;
use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;

final readonly class BuildJobSubmissionService
{
    public function __construct(
        private BuildJobRepositoryInterface $buildJobRepository,
        private BuildJobDispatcherInterface $dispatcher,
        private PlatformLookupInterface $platformLookup,
        private FirmwareRepositoryInterface $firmwares,
        private FirmwareTransactionInterface $transaction,
        private FirmwareGenerationAttemptRepositoryInterface $attempts,
        private FirmwareConfigurationRevisionRepositoryInterface $revisions,
    ) {
    }

    public function submit(
        string $firmwareId,
        string $projectId,
        BuildTarget $target,
        ?string $submittedByUserId = null,
    ): BuildJob {
        if (!$this->platformLookup->isSelectable($target->platformCode)) {
            throw new DomainException(sprintf(
                'Platform "%s" is not selectable for compilation.',
                $target->platformCode,
            ));
        }

        $job = $this->transaction->transactional(
            function () use (
                $firmwareId,
                $projectId,
                $target,
                $submittedByUserId,
            ): BuildJob {
                $firmware = $this->firmwares->findByIdForUpdate($firmwareId);

                if (
                    $firmware === null
                    || $firmware->getId() !== $firmwareId
                    || $firmware->getProjectId() !== $projectId
                    || $firmware->isDeleted()
                ) {
                    throw new DomainException(
                        'Firmware is unavailable for compilation.',
                    );
                }

                if ($firmware->getStatus() !== FirmwareStatus::GENERATED) {
                    throw new DomainException(
                        'Generated firmware source is required before compilation.',
                    );
                }

                $currentAttemptId = $firmware->getGenerationAttemptId();

                if ($currentAttemptId === null) {
                    throw new DomainException(
                        'Firmware has no persisted generation attempt. Regenerate its source before compilation.',
                    );
                }

                // Firmware is locked first, followed by its generation attempt.
                $attempt = $this->attempts->findByIdForUpdate(
                    $currentAttemptId->getValue(),
                );

                if (
                    $attempt === null
                    || $attempt->getId() !== $currentAttemptId->getValue()
                    || $attempt->getFirmwareId() !== $firmware->getId()
                ) {
                    throw new DomainException(
                        'The current firmware generation attempt could not be verified.',
                    );
                }

                if ($attempt->getStatus() !== FirmwareGenerationAttemptStatus::GENERATED) {
                    throw new DomainException(
                        'The current firmware generation attempt has not completed successfully.',
                    );
                }

                $revisionId = $attempt->getConfigurationRevisionId();

                if (
                    $firmware->getCurrentConfigurationRevisionId() !== $revisionId
                ) {
                    throw new DomainException(
                        'The generation attempt does not match the currently selected firmware configuration revision.',
                    );
                }

                $revision = $this->revisions->findById($revisionId);

                if (
                    $revision === null
                    || $revision->getFirmwareId() !== $firmware->getId()
                    || !$revision->verifyIntegrity()
                ) {
                    throw new DomainException(
                        'The firmware configuration revision is unavailable or failed its integrity check.',
                    );
                }

                $firmwareSnapshot = $firmware->getGenerationSnapshot();
                $firmwareSnapshotChecksum = $firmware->getGenerationSnapshotChecksum();

                if (
                    $firmwareSnapshot === null
                    || $firmwareSnapshotChecksum === null
                    || !hash_equals(
                        $firmwareSnapshotChecksum,
                        $firmwareSnapshot->getChecksum(),
                    )
                ) {
                    throw new DomainException(
                        'The firmware generation snapshot is missing or failed its integrity check.',
                    );
                }

                $attemptSnapshot = $attempt->getSnapshot();

                if (
                    !hash_equals(
                        $firmwareSnapshotChecksum,
                        $attempt->getSnapshotChecksum(),
                    )
                    || !$firmwareSnapshot->hasSameContent($attemptSnapshot)
                ) {
                    throw new DomainException(
                        'The generation attempt snapshot does not match the generated firmware snapshot.',
                    );
                }

                // Also verifies the persisted source-file manifest checksum.
                if ($attempt->getSourceFiles() === []) {
                    throw new DomainException(
                        'The completed generation attempt contains no verified source files.',
                    );
                }

                $created = BuildJob::create(
                    firmwareId: $firmware->getId(),
                    projectId: $projectId,
                    target: $target,
                    submittedByUserId: $submittedByUserId,
                    configurationRevisionId: $revisionId,
                    generationAttemptId: $attempt->getId(),
                    generationSnapshotChecksum: $attempt->getSnapshotChecksum(),
                );

                $this->buildJobRepository->save($created);

                return $created;
            },
        );

        // Persist first. If dispatch fails, the queued job remains available
        // for a recovery process to redispatch later.
        $this->dispatcher->dispatch($job->getId());

        return $job;
    }
}
