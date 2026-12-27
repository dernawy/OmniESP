<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\ValueObject;

use App\Modules\Hardware\Domain\Entity\HardwareComponentConnection;

/**
 * Represents a component connection selected for a project configuration.
 *
 * consumerReference is a stable identifier supplied by the calling module.
 * It allows pin assignments and resource allocations to refer to the same
 * component instance without importing Project module entities.
 */
final readonly class HardwareComponentSelection
{
    public function __construct(private HardwareComponentConnection $connection, private string $consumerReference,) {

        if (trim($this->consumerReference) === '') {
            throw new \InvalidArgumentException('A component consumer reference is required.');
        }
    }

    public function getConnection(): HardwareComponentConnection
    {
        return $this->connection;
    }

    public function getConsumerReference(): string
    {
        return $this->consumerReference;
    }
}
