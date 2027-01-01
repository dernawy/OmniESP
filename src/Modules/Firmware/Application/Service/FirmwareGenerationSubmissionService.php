<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareGenerationContextProviderInterface;
use App\Modules\Firmware\Application\Contract\FirmwareGenerationDispatcherInterface;
use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Application\Message\GenerateFirmwareMessage;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\PlatformCatalog\Application\Contract\PlatformLookupInterface;
use DomainException;
use Throwable;

final readonly class FirmwareGenerationSubmissionService
{
    public function __construct(
        private FirmwareRepositoryInterface $firmwareRepository,
        private FirmwareGenerationDispatcherInterface $dispatcher,
        private PlatformLookupInterface $platformLookup,
        private FirmwareGenerationContextProviderInterface $contextProvider,
        private FirmwareTransactionInterface $transaction,
        private FirmwareConfigurationRevisionRepositoryInterface $revisionRepository,
        private FirmwareGenerationAttemptRepositoryInterface $attemptRepository,
    ) {
    }

    public function submit(string $firmwareId, FirmwareGenerationConfiguration $configuration,): Firmware {

        if (!$this->platformLookup->exists($configuration->platformCode)) {
            throw new DomainException(sprintf(
                'Cannot generate firmware: platform "%s" is not registered in PlatformCatalog.',
                $configuration->platformCode,
            ));
        }

        /** @var array{firmware: Firmware, attemptId: FirmwareGenerationAttemptId} $submission */
        $submission = $this->transaction->transactional(

            function () use ($firmwareId, $configuration): array {

                $firmware = $this->firmwareRepository->findByIdForUpdate($firmwareId);

                if (!$firmware instanceof Firmware) {
                    throw new DomainException(sprintf('Firmware "%s" was not found.', $firmwareId,));
                }

                if ($firmware->isDeleted()) {
                    throw new DomainException('Deleted firmware cannot be queued for generation.',);
                }

                $revision = $this->resolveConfigurationRevision($firmware, $configuration,);

                $snapshotData = $this->contextProvider->createSnapshot($firmware->getProjectId(), $firmware->getDeviceId(),)->toArray();

                $snapshotData['generation_configuration'] = $revision->getConfiguration()->toArray();

                $snapshot = new \App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot($snapshotData,);

                $attemptId = FirmwareGenerationAttemptId::generate();

                $attempt = FirmwareGenerationAttempt::create($firmware->getId(), $revision->getId(), $snapshot, $attemptId,);

                $firmware->queueGeneration($configuration, $snapshot, $attemptId,);

                $this->attemptRepository->save($attempt);
                $this->firmwareRepository->save($firmware);

                return [
                    'firmware' => $firmware,
                    'attemptId' => $attemptId,
                ];
            },
        );

        try {
            $this->dispatcher->dispatch(new GenerateFirmwareMessage($firmwareId, $submission['attemptId']->getValue(),),);
        }
        catch (Throwable $exception) {

            $this->failQueuedSubmission($firmwareId, $submission['attemptId'],);

            throw new DomainException('The firmware generation job could not be queued. Please try again.', previous: $exception,);
        }

        return $submission['firmware'];
    }

    private function resolveConfigurationRevision(Firmware $firmware, FirmwareGenerationConfiguration $configuration,): FirmwareConfigurationRevision {

        $selectedRevisionId = $firmware->getCurrentConfigurationRevisionId();

        if ($selectedRevisionId !== null) {

            $revision = $this->revisionRepository->findByIdForUpdate($selectedRevisionId);

            if (!$revision instanceof FirmwareConfigurationRevision) {
                throw new DomainException('The selected firmware configuration revision could not be found.');
            }

            if ($revision->getFirmwareId() !== $firmware->getId()) {
                throw new DomainException('The selected configuration revision does not belong to this firmware.');
            }

            if (!$revision->verifyIntegrity()) {
                throw new DomainException('The selected firmware configuration revision failed its integrity check.');
            }

            // Reuse the current revision when the submitted configuration is identical.
            if ($revision->getConfiguration()->toArray() === $configuration->toArray()) {
                return $revision;
            }
        }

        // Create a new immutable revision when the submitted configuration has changed.
        // The old revision remains untouched and available in revision history.
        $newRevision = FirmwareConfigurationRevision::create($firmware->getId(), $this->revisionRepository->nextRevisionNumber($firmware->getId()), $configuration,);

        $firmware->applyConfigurationRevision($newRevision);
        $this->revisionRepository->save($newRevision);

        return $newRevision;
    }

    private function failQueuedSubmission(string $firmwareId, FirmwareGenerationAttemptId $attemptId,): void {

        $this->transaction->transactional(

            function () use ($firmwareId, $attemptId): void {

                $firmware = $this->firmwareRepository->findByIdForUpdate($firmwareId,);

                $attempt = $this->attemptRepository->findByIdForUpdate($attemptId->getValue(),);

                if (!$firmware instanceof Firmware || !$attempt instanceof FirmwareGenerationAttempt || $firmware->getGenerationAttemptId()?->equals($attemptId) !== true) {
                    return;
                }

                if ($attempt->getStatus() !== FirmwareGenerationAttemptStatus::QUEUED) {
                    return;
                }

                if ($firmware->getStatus() !== FirmwareStatus::QUEUED) {
                    return;
                }

                $failureMessage = 'The generation worker could not be reached. Please try again.';

                $attempt->fail($failureMessage);
                $firmware->failQueuedGeneration($failureMessage);

                $this->attemptRepository->save($attempt);
                $this->firmwareRepository->save($firmware);
            },
        );
    }
}
