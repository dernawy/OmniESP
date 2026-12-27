<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Entity\FirmwareGenerationAttempt;
use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\Repository\FirmwareGenerationAttemptRepositoryInterface;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;

final readonly class FirmwareGenerationHeartbeatService
{
    public function __construct(
        private FirmwareRepositoryInterface $firmwareRepository,
        private FirmwareTransactionInterface $transaction,
        private ?FirmwareGenerationAttemptRepositoryInterface $attemptRepository = null,
    ) {
    }

    public function heartbeat(
        string $firmwareId,
        FirmwareGenerationAttemptId $attemptId,
        int $leaseDurationSeconds = 120,
        ?int $progress = null,
        ?string $message = null,
        bool $requirePersistedAttempt = false,
    ): Firmware {
        return $this->transaction->transactional(
            function () use (
                $firmwareId,
                $attemptId,
                $leaseDurationSeconds,
                $progress,
                $message,
                $requirePersistedAttempt,
            ): Firmware {
                $firmware = $this->firmwareRepository->findByIdForUpdate($firmwareId);

                if (!$firmware instanceof Firmware) {
                    throw new \DomainException(
                        sprintf('Firmware "%s" was not found.', $firmwareId),
                    );
                }

                $firmware->renewGenerationLease($attemptId, $leaseDurationSeconds);

                if ($message !== null) {
                    $firmware->reportGenerationProgress($attemptId, $progress, $message);
                }

                if ($requirePersistedAttempt && $this->attemptRepository === null) {
                    throw new \LogicException(
                        'Persisted generation-attempt synchronization is not configured.',
                    );
                }

                if ($this->attemptRepository !== null) {
                    $attempt = $this->attemptRepository->findByIdForUpdate(
                        $attemptId->getValue(),
                    );

                    if ($attempt === null) {
                        if ($requirePersistedAttempt) {
                            throw new \DomainException(
                                'The persisted firmware generation attempt could not be found.',
                            );
                        }
                    } else {
                        if (
                            !$attempt instanceof FirmwareGenerationAttempt
                            || $attempt->getFirmwareId() !== $firmware->getId()
                            || $attempt->getStatus() !== FirmwareGenerationAttemptStatus::GENERATING
                        ) {
                            throw new \DomainException(
                                'The persisted generation attempt is no longer active for this firmware.',
                            );
                        }

                        $attempt->heartbeat(
                            $leaseDurationSeconds,
                            $progress,
                            $message,
                        );

                        $this->attemptRepository->save($attempt);
                    }
                }

                $this->firmwareRepository->save($firmware);

                return $firmware;
            },
        );
    }
}
