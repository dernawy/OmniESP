<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\DTO;

final readonly class FirmwareIntegrityAssessment
{
    /**
     * @param list<string> $reasons
     */
    public function __construct(
        public bool $corrupted,
        public array $reasons = [],
    ) {
    }

    public static function valid(): self
    {
        return new self(false);
    }

    /**
     * @param list<string> $reasons
     */
    public static function corrupted(array $reasons): self
    {
        return new self(true, array_values(array_unique($reasons)));
    }
}
