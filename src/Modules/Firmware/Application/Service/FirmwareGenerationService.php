<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareArtifactStorageInterface;
use App\Modules\Firmware\Application\Contract\FirmwareGenerationContextProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareSourceGeneratorInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Application\Contract\FirmwareLibrarySourceProviderInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;

/**
 * Coordinates firmware source generation and artifact persistence.
 *
 * This service generates source files only. It never compiles firmware
 * or deploys generated artifacts.
 */
final readonly class FirmwareGenerationService
{
    private const MAX_FILES = 1000;
    private const MAX_TOTAL_SIZE = 100 * 1024 * 1024;

    public function __construct(
        private FirmwareRepositoryInterface $firmwareRepository,
        private FirmwareGenerationContextProviderInterface $contextProvider,
        private FirmwareSourceGeneratorInterface $sourceGenerator,
        private FirmwareLibrarySourceProviderInterface $librarySourceProvider,
        private FirmwareArtifactStorageInterface $artifactStorage,
        private FirmwareGenerationHeartbeatService $heartbeatService,
        private FirmwareTransactionInterface $transaction,
        private readonly PlatformLookupInterface $platformLookup,
        private ?FirmwareGenerationAttemptRepositoryInterface $attemptRepository = null,
        private ?FirmwareConfigurationRevisionRepositoryInterface $revisionRepository = null,
    ) {
    }

    /**
     * Fails a queued firmware generation and its persisted attempt atomically.
     *
     * Stale messages cannot fail a newer generation attempt.
     */
    public function failQueuedGeneration(string $firmwareId, FirmwareGenerationAttemptId $attemptId, string $message,): bool {

        if ($this->attemptRepository === null) {
            throw new \LogicException('Queued generation failure synchronization is not configured.',);
        }

        return $this->transaction->transactional(

            function () use ($firmwareId, $attemptId, $message): bool {

                // Preserve the lifecycle lock order: Firmware first, attempt second.
                $firmware = $this->firmwareRepository->findByIdForUpdate($firmwareId);

                if (!$firmware instanceof Firmware || $firmware->getStatus() !== FirmwareStatus::QUEUED || $firmware->getGenerationAttemptId()?->equals($attemptId) !== true) {
                    return false;
                }

                $attempt = $this->attemptRepository->findByIdForUpdate($attemptId->getValue(),);

                if (!$attempt instanceof FirmwareGenerationAttempt || $attempt->getFirmwareId() !== $firmware->getId() || $attempt->getStatus() !== FirmwareGenerationAttemptStatus::QUEUED) {
                    return false;
                }

                $safeMessage = trim($message);

                if ($safeMessage === '' || mb_strlen($safeMessage) > 2000) {
                    throw new \InvalidArgumentException('The queued generation failure message is invalid.',);
                }

                $attempt->fail($safeMessage);
                $firmware->failQueuedGeneration($safeMessage);

                $this->attemptRepository->save($attempt);
                $this->firmwareRepository->save($firmware);

                return true;
            },
        );
    }

    /**
     * Generates firmware using the immutable configuration revision and
     * snapshot belonging to the persisted generation attempt.
     * @throws \Throwable
     */
    public function generateQueued(string $firmwareId, FirmwareGenerationAttemptId $attemptId,): Firmware {

        if ($this->attemptRepository === null || $this->revisionRepository === null) {
            throw new \LogicException('Queued firmware generation requires generation-attempt and configuration-revision repositories.',);
        }

        /** @var array{
         *     firmware: Firmware,
         *     attempt: FirmwareGenerationAttempt,
         *     revision: FirmwareConfigurationRevision
         * } $queuedGeneration
         */
        $queuedGeneration = $this->transaction->transactional(

            function () use ($firmwareId, $attemptId): array {

                $firmware = $this->firmwareRepository->findByIdForUpdate($firmwareId);

                if (!$firmware instanceof Firmware) {
                    throw new DomainException(sprintf('Firmware "%s" was not found.', $firmwareId),);
                }

                if ($firmware->getStatus() !== FirmwareStatus::QUEUED) {
                    throw new DomainException('The firmware is no longer queued for generation.',);
                }

                if ($firmware->getGenerationAttemptId()?->equals($attemptId) !== true) {
                    throw new DomainException('The queued firmware does not reference the requested generation attempt.',);
                }

                $attempt = $this->attemptRepository->findByIdForUpdate($attemptId->getValue(),);

                if (!$attempt instanceof FirmwareGenerationAttempt) {
                    throw new DomainException('The persisted firmware generation attempt could not be found.',);
                }

                if ($attempt->getFirmwareId() !== $firmware->getId()) {
                    throw new DomainException('The generation attempt does not belong to this firmware.',);
                }

                if ($attempt->getStatus() !== FirmwareGenerationAttemptStatus::QUEUED) {
                    throw new DomainException('The persisted firmware generation attempt is no longer queued.',);
                }

                $revisionId = $firmware->getCurrentConfigurationRevisionId();

                if ($revisionId === null || $revisionId !== $attempt->getConfigurationRevisionId()) {
                    throw new DomainException('The generation attempt does not reference the firmware current configuration revision.',);
                }

                $revision = $this->revisionRepository->findByIdForUpdate($revisionId,);

                if (!$revision instanceof FirmwareConfigurationRevision) {
                    throw new DomainException('The immutable firmware configuration revision could not be found.',);
                }

                if ($revision->getFirmwareId() !== $firmware->getId()) {
                    throw new DomainException(
                        'The configuration revision does not belong to this firmware.',
                    );
                }

                if (!$revision->verifyIntegrity()) {
                    throw new DomainException('The immutable firmware configuration revision failed its integrity check.',);
                }

                $configuration = $revision->getConfiguration();
                $attemptSnapshot = $attempt->getSnapshot();
                $firmwareSnapshot = $firmware->getGenerationSnapshot();

                if ($firmwareSnapshot === null || !hash_equals($firmware->getGenerationSnapshotChecksum() ?? '', $firmwareSnapshot->getChecksum(),) || !$attemptSnapshot->hasSameContent($firmwareSnapshot) || !hash_equals($attempt->getSnapshotChecksum(), $attemptSnapshot->getChecksum(),)) {
                    throw new DomainException('The persisted generation snapshot does not match the firmware snapshot or failed its integrity check.',);
                }

                if ($firmware->getGenerationConfiguration()?->toArray() !== $configuration->toArray()) {
                    throw new DomainException('The firmware configuration does not match its immutable configuration revision.',);
                }

                return [
                    'firmware' => $firmware,
                    'attempt' => $attempt,
                    'revision' => $revision,
                ];
            },
        );

        return $this->generate(
            $firmwareId,
            $queuedGeneration['revision']->getConfiguration(),
            $attemptId,
        );
    }

    public function generate(string $firmwareId, FirmwareGenerationConfiguration $configuration, ?FirmwareGenerationAttemptId $persistedAttemptId = null,): Firmware  {

        $firmware = $this->firmwareRepository->findById($firmwareId);

        if ($firmware === null) {
            throw new \DomainException(sprintf('Firmware "%s" was not found.', $firmwareId,));
        }

        if (!$firmware->getStatus()->canStartGeneration() && $firmware->getStatus() !== FirmwareStatus::QUEUED) {
            throw new \DomainException(sprintf('Firmware "%s" cannot start generation from status "%s".', $firmwareId, $firmware->getStatus()->value,));
        }

        // Validate the configuration supplied to this operation.
        // Queued requests carry their persisted snapshot; synchronous draft requests capture one here.
        if (!$this->platformLookup->exists($configuration->platformCode)) {
            throw new \DomainException(sprintf('Cannot generate firmware: platform "%s" is not registered in PlatformCatalog.', $configuration->platformCode,));
        }

        if ($persistedAttemptId === null) {
            throw new DomainException('Firmware generation must be started through a persisted generation attempt.',);
        }

        if ($this->attemptRepository === null || $this->revisionRepository === null) {
            throw new \LogicException('Firmware generation requires generation-attempt and configuration-revision repositories.',);
        }

        $snapshot = $firmware->getGenerationSnapshot();

        if ($firmware->getStatus() === FirmwareStatus::QUEUED) {

            $savedConfiguration = $firmware->getGenerationConfiguration();

            if ($snapshot === null || $savedConfiguration === null || $savedConfiguration->toArray() !== $configuration->toArray()) {
                throw new \DomainException('The queued firmware generation snapshot is missing or does not match its saved configuration.');
            }

            if (!hash_equals($firmware->getGenerationSnapshotChecksum() ?? '', $snapshot->getChecksum())) {
                throw new \DomainException('The queued firmware generation snapshot failed its integrity check.');
            }
        }
        else
        {
            $snapshot = null;
        }

        $attemptId = $persistedAttemptId ?? FirmwareGenerationAttemptId::generate();
        $attemptIdValue = $attemptId->getValue();

        // Acquire the worker lock before persisting GENERATING.
        // A failed acquisition must not leave the firmware in that state.
        if (!$this->artifactStorage->acquireWorkerLock($firmwareId, $attemptIdValue)) {
            throw new \RuntimeException(sprintf('A generation worker lock could not be acquired for firmware "%s".', $firmwareId,));
        }

        try {

            $snapshot ??= $this->contextProvider->createSnapshot($firmware->getProjectId(), $firmware->getDeviceId());

            $this->startGenerationAttempt(
                $firmwareId,
                $configuration,
                $snapshot,
                $attemptId,
                $persistedAttemptId !== null,
            );

            $this->heartbeatService->heartbeat($firmwareId, $attemptId, 120, null, 'Generating firmware source files.', $persistedAttemptId !== null,);

            $generatedFiles = [];
            $generatedPaths = [];
            $totalSize = 0;

            $sourceGroups = [
                'Generating firmware project files.' => fn (): iterable => $this->sourceGenerator->generate($configuration, $snapshot),
                'Adding selected library source files.' => fn (): iterable => $this->librarySourceProvider->provide($snapshot),
            ];

            foreach ($sourceGroups as $stageMessage => $sourceProvider) {

                $this->heartbeatService->heartbeat($firmwareId, $attemptId, 120, null, $stageMessage, $persistedAttemptId !== null,);

                foreach ($sourceProvider() as $sourceFile) {

                    $this->assertCurrentAttempt($firmwareId, $attemptId);

                    if (!$sourceFile instanceof FirmwareSourceFile) {
                        throw new \UnexpectedValueException('Every source provider must yield FirmwareSourceFile instances.',);
                    }

                    if (count($generatedFiles) >= self::MAX_FILES) {
                        throw new \DomainException('Firmware generation exceeded the maximum of 1000 source files.',);
                    }

                    $path = $sourceFile->getPath();
                    $this->heartbeatService->heartbeat($firmwareId, $attemptId, 120, null, sprintf('Storing generated source file: %s', mb_substr($path, 0, 180)), $persistedAttemptId !== null,);
                    $collisionKey = strtolower($path);

                    if (isset($generatedPaths[$collisionKey])) {
                        throw new \DomainException(sprintf('Duplicate or case-colliding generated source file path "%s".', $path,));
                    }

                    $totalSize += $sourceFile->getSize();

                    if ($totalSize > self::MAX_TOTAL_SIZE) {
                        throw new \DomainException('Firmware generation exceeded the maximum total source size of 100 MiB.',);
                    }

                    $this->artifactStorage->store($firmwareId, $attemptIdValue, $sourceFile,);

                    $generatedPaths[$collisionKey] = true;

                    $generatedFiles[] = FirmwareSourceFileMetadata::fromSourceFile($sourceFile,);
                }
            }

            if ($generatedFiles === []) {
                throw new \DomainException('Firmware generation did not produce any source files.',);
            }

            $this->assertCurrentAttempt($firmwareId, $attemptId);
            $this->heartbeatService->heartbeat($firmwareId, $attemptId, 120, null, 'Finalizing the firmware artifact manifest.', $persistedAttemptId !== null,);

            return $this->completeAttempt($firmwareId, $attemptId, $generatedFiles, $persistedAttemptId !== null,);

        }
        catch (\Throwable $exception) {

            $this->recoverFailedAttempt($firmwareId, $attemptId, $exception, $persistedAttemptId !== null,);

            throw $exception;
        }
        finally
        {
            $this->artifactStorage->releaseWorkerLock($firmwareId, $attemptIdValue,);
        }
    }

    /**
     * Verifies that this worker still owns the active generation attempt.
     */
    private function assertCurrentAttempt(string $firmwareId, FirmwareGenerationAttemptId $attemptId): void {

        $current = $this->firmwareRepository->findById($firmwareId);

        if ($current === null) {
            throw new \DomainException('The firmware was removed while generation was running.');
        }

        if ($current->getStatus() !== FirmwareStatus::GENERATING || $current->getGenerationAttemptId()?->equals($attemptId) !== true) {
            throw new \DomainException('The generation attempt is no longer active.');
        }
    }

    /**
        * Marks the current firmware and persisted generation attempt as failed.
        *
        * Both records are locked and updated in one transaction. A stale worker
        * must never fail a newer generation attempt.
    */
    private function recoverFailedAttempt(string $firmwareId, FirmwareGenerationAttemptId $attemptId, \Throwable $originalException, bool $persistedAttempt,): void {

        $failed = false;

        try {
            $failed = $this->transaction->transactional(

                function () use ($firmwareId, $attemptId, $originalException, $persistedAttempt,): bool {

                    $firmware = $this->firmwareRepository->findByIdForUpdate($firmwareId);

                    if (!$firmware instanceof Firmware || $firmware->getStatus() !== FirmwareStatus::GENERATING || $firmware->getGenerationAttemptId()?->equals($attemptId) !== true) {
                        return false;
                    }

                    $attempt = null;

                    if ($persistedAttempt) {
                        if ($this->attemptRepository === null) {
                            throw new \LogicException('Persisted generation-attempt synchronization is not configured.',);
                        }

                        $attempt = $this->attemptRepository->findByIdForUpdate($attemptId->getValue(),);

                        if (!$attempt instanceof FirmwareGenerationAttempt || $attempt->getFirmwareId() !== $firmware->getId() || $attempt->getStatus() !== FirmwareGenerationAttemptStatus::GENERATING) {
                            throw new DomainException('The persisted generation attempt is missing or is no longer active.',);
                        }
                    }

                    $safeMessage = $originalException instanceof DomainException ? $originalException->getMessage() : 'Firmware generation failed unexpectedly. Check the application logs.';

                    $firmware->failGeneration($attemptId, $safeMessage);

                    if ($attempt instanceof FirmwareGenerationAttempt) {
                        $attempt->fail($safeMessage);
                        $this->attemptRepository->save($attempt);
                    }

                    $this->firmwareRepository->save($firmware);

                    return true;
                },
            );
        }
        catch (\Throwable) {
            // Preserve the original generation exception.
            return;
        }

        if (!$failed) {
            return;
        }

        try {
            $this->artifactStorage->delete($firmwareId, $attemptId->getValue());
        }
        catch (\Throwable) {
            // Cleanup can be retried by a separate artifact-cleanup process.
        }
    }

    /**
     * Completes generation only if this worker still owns the current attempt.
     *
     * Firmware and its persisted generation attempt are completed atomically.
     *
     * @param list<FirmwareSourceFileMetadata> $metadata
     *
     * @throws \DomainException If the attempt is no longer current.
     */
    private function completeAttempt(string $firmwareId, FirmwareGenerationAttemptId $attemptId, array $metadata, bool $persistedAttempt,): Firmware {

        return $this->transaction->transactional(

            function () use ($firmwareId, $attemptId, $metadata, $persistedAttempt,): Firmware {

                $firmware = $this->firmwareRepository->findByIdForUpdate($firmwareId);

                if (!$firmware instanceof Firmware || $firmware->getStatus() !== FirmwareStatus::GENERATING || $firmware->getGenerationAttemptId()?->equals($attemptId) !== true) {
                    throw new DomainException('This generation worker no longer owns the current firmware attempt.',);
                }

                $attempt = null;

                if ($persistedAttempt) {
                    if ($this->attemptRepository === null) {
                        throw new \LogicException('Persisted generation-attempt synchronization is not configured.',);
                    }

                    $attempt = $this->attemptRepository->findByIdForUpdate($attemptId->getValue(),);

                    if (!$attempt instanceof FirmwareGenerationAttempt || $attempt->getFirmwareId() !== $firmware->getId() || $attempt->getStatus() !== FirmwareGenerationAttemptStatus::GENERATING) {
                        throw new DomainException('The persisted generation attempt is missing or is no longer active.',);
                    }

                    // Validate and finalize the persisted manifest in the same transaction.
                    $attempt->complete($metadata);
                    $this->attemptRepository->save($attempt);
                }

                $firmware->completeGeneration($metadata, $attemptId);

                $this->firmwareRepository->save($firmware);

                return $firmware;
            },
        );
    }

    /**
     * Starts Firmware and its persisted generation attempt atomically.
     *
     * Firmware is always locked before the attempt to preserve the lifecycle
     * lock order used by heartbeat and terminal transitions.
     */
    private function startGenerationAttempt(
        string $firmwareId,
        FirmwareGenerationConfiguration $configuration,
        FirmwareGenerationSnapshot $snapshot,
        FirmwareGenerationAttemptId $attemptId,
        bool $persistedAttempt,
    ): void {
        $this->transaction->transactional(
            function () use (
                $firmwareId,
                $configuration,
                $snapshot,
                $attemptId,
                $persistedAttempt,
            ): void {
                $firmware = $this->firmwareRepository->findByIdForUpdate($firmwareId);

                if (!$firmware instanceof Firmware) {
                    throw new DomainException(
                        sprintf('Firmware "%s" was not found.', $firmwareId),
                    );
                }

                $attempt = null;

                if ($persistedAttempt) {
                    if ($this->attemptRepository === null) {
                        throw new \LogicException(
                            'Persisted generation-attempt synchronization is not configured.',
                        );
                    }

                    if (
                        $firmware->getStatus() !== FirmwareStatus::QUEUED
                        || $firmware->getGenerationAttemptId()?->equals($attemptId) !== true
                    ) {
                        throw new DomainException(
                            'The queued firmware no longer belongs to this generation attempt.',
                        );
                    }

                    $attempt = $this->attemptRepository->findByIdForUpdate(
                        $attemptId->getValue(),
                    );

                    if (
                        !$attempt instanceof FirmwareGenerationAttempt
                        || $attempt->getFirmwareId() !== $firmware->getId()
                        || $attempt->getStatus() !== FirmwareGenerationAttemptStatus::QUEUED
                    ) {
                        throw new DomainException(
                            'The persisted generation attempt is missing, belongs to another firmware, or is no longer queued.',
                        );
                    }

                    if (
                        $firmware->getCurrentConfigurationRevisionId()
                        !== $attempt->getConfigurationRevisionId()
                        || $firmware->getGenerationConfiguration()?->toArray()
                        !== $configuration->toArray()
                    ) {
                        throw new DomainException(
                            'The queued firmware configuration no longer matches its persisted generation attempt.',
                        );
                    }

                    $firmwareSnapshot = $firmware->getGenerationSnapshot();

                    if (
                        $firmwareSnapshot === null
                        || !hash_equals(
                            $firmware->getGenerationSnapshotChecksum() ?? '',
                            $firmwareSnapshot->getChecksum(),
                        )
                        || !$snapshot->hasSameContent($firmwareSnapshot)
                        || !$attempt->getSnapshot()->hasSameContent($snapshot)
                        || !hash_equals(
                            $attempt->getSnapshotChecksum(),
                            $snapshot->getChecksum(),
                        )
                    ) {
                        throw new DomainException(
                            'The persisted generation snapshot failed its integrity or consistency check.',
                        );
                    }

                    $attempt->start(120);
                } elseif (!$firmware->getStatus()->canStartGeneration()) {
                    throw new DomainException(
                        sprintf(
                            'Firmware "%s" cannot start generation from status "%s".',
                            $firmwareId,
                            $firmware->getStatus()->value,
                        ),
                    );
                }

                $firmware->startGeneration(
                    $configuration,
                    $snapshot,
                    $attemptId,
                );

                if ($attempt instanceof FirmwareGenerationAttempt) {
                    $this->attemptRepository->save($attempt);
                }

                $this->firmwareRepository->save($firmware);
            },
        );
    }
}
