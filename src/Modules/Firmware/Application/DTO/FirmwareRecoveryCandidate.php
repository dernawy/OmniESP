<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\DTO;

/**
 * Describes a firmware generation attempt eligible for recovery inspection.
 *
 * The attempt ID is included so recovery can verify that the attempt has
 * not changed between candidate discovery and recovery.
 */
final readonly class FirmwareRecoveryCandidate
{
    public function __construct(
        public string $firmwareId,
        public string $projectId,
        public string $deviceId,
        public string $attemptId,
        public \DateTimeImmutable $generationStartedAt,
        public \DateTimeImmutable $lastHeartbeatAt,
        public \DateTimeImmutable $leaseExpiresAt,
    ) {
        foreach (
            [
                $firmwareId,
                $projectId,
                $deviceId,
                $attemptId,
            ] as $identifier
        ) {
            if (trim($identifier) === '') {
                throw new \InvalidArgumentException(
                    'Recovery candidate identifiers cannot be empty.'
                );
            }
        }
    }
}
