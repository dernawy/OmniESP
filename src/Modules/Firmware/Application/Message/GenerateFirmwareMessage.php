<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Message;

final readonly class GenerateFirmwareMessage
{
    public function __construct(
        public string $firmwareId,
        public string $attemptId,
    ) {
    }
}
