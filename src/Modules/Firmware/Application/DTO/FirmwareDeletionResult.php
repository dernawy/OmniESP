<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\DTO;

use App\Modules\Firmware\Domain\Entity\Firmware;

final readonly class FirmwareDeletionResult
{
    /**
     * @param list<string> $buildJobIds
     */
    public function __construct(
        public Firmware $firmware,
        public bool $wasCorrupted,
        public bool $binaryArchiveCreated,
        public array $buildJobIds,
    ) {
    }
}
