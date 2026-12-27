<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareConfigurationRevision;
use App\Modules\Firmware\Domain\Repository\FirmwareConfigurationRevisionRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use DomainException;

/**
 * Creates and applies immutable firmware configuration revisions.
 */
final readonly class FirmwareConfigurationRevisionService
{
    public function __construct(
        private FirmwareRepositoryInterface $firmwareRepository,
        private FirmwareConfigurationRevisionRepositoryInterface $revisionRepository,
        private FirmwareTransactionInterface $transaction,
    ) {
    }

    /**
     * Creates a new immutable revision and selects it on the firmware.
     *
     * Revision numbering is calculated while the firmware row is locked,
     * preventing concurrent saves from allocating the same revision number.
     */
    public function saveConfiguration(string $firmwareId, FirmwareGenerationConfiguration $configuration, ?string $createdByUserId = null,): FirmwareConfigurationRevision {
        return $this->transaction->transactional(
            function () use ($firmwareId, $configuration, $createdByUserId): FirmwareConfigurationRevision {
                $firmware = $this->lockEditableFirmware($firmwareId);

                $revision = FirmwareConfigurationRevision::create($firmware->getId(), $this->revisionRepository->nextRevisionNumber($firmware->getId()), $configuration, $createdByUserId,);

                $firmware->applyConfigurationRevision($revision);

                $this->revisionRepository->save($revision);
                $this->firmwareRepository->save($firmware);

                return $revision;
            }
        );
    }

    /**
     * Applies an existing revision belonging to the requested firmware.
     *
     * Applying a historical revision does not create a new revision record.
     */
    public function applyRevision(string $firmwareId, string $revisionId,): FirmwareConfigurationRevision {
        return $this->transaction->transactional(
            function () use ($firmwareId, $revisionId): FirmwareConfigurationRevision {
                $firmware = $this->lockEditableFirmware($firmwareId);

                $revision = $this->revisionRepository->findByIdForUpdate($revisionId);

                if (!$revision instanceof FirmwareConfigurationRevision) {
                    throw new DomainException('The requested firmware configuration revision was not found.');
                }

                if ($revision->getFirmwareId() !== $firmware->getId()) {
                    throw new DomainException('The requested configuration revision does not belong to this firmware.');
                }

                if (!$revision->verifyIntegrity()) {
                    throw new DomainException('The requested firmware configuration revision failed its integrity check.');
                }

                $firmware->applyConfigurationRevision($revision);
                $this->firmwareRepository->save($firmware);

                return $revision;
            }
        );
    }

    /**
     * Locks the firmware and verifies that it can be edited.
     */
    private function lockEditableFirmware(string $firmwareId): Firmware
    {
        $firmware = $this->firmwareRepository->findByIdForUpdate($firmwareId);

        if (!$firmware instanceof Firmware) {
            throw new DomainException(sprintf('Firmware "%s" was not found.', $firmwareId));
        }

        if ($firmware->isDeleted()) {
            throw new DomainException('Deleted firmware configuration cannot be modified.');
        }

        return $firmware;
    }
}
