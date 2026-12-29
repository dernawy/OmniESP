<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Integration\PlatformIO;

final readonly class PlatformIoProcessResult
{
    public function __construct(
        public int $exitCode,
        public string $standardOutput = '',
        public string $standardError = '',
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->exitCode === 0;
    }
}
