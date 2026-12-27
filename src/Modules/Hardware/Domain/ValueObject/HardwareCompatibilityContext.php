<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\ValueObject;

use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwareResourceAllocation;

/**
 * Supplies all hardware-related data required for compatibility validation.
 *
 * Arrays are deliberately passed as typed domain objects rather than
 * Project entities. This keeps the Hardware module independent and allows
 * other modules to build this context through their own application layer.
 */
final readonly class HardwareCompatibilityContext
{
    /**
     * @param list<HardwareComponentSelection> $componentSelections
     * @param list<HardwarePinSelection> $pinSelections
     * @param list<HardwareResourceAllocation> $resourceAllocations
     */
    public function __construct(private string $projectReference, private HardwareModel $hardwareModel, private array $componentSelections = [], private array $pinSelections = [], private array $resourceAllocations = [],) {

        if (trim($this->projectReference) === '') {
            throw new \InvalidArgumentException('A project reference is required.');
        }

        foreach ($this->componentSelections as $selection) {
            if (!$selection instanceof HardwareComponentSelection) {
                throw new \InvalidArgumentException('Invalid component selection supplied to the validation context.');
            }
        }

        foreach ($this->pinSelections as $selection) {
            if (!$selection instanceof HardwarePinSelection) {
                throw new \InvalidArgumentException('Invalid pin selection supplied to the validation context.');
            }
        }

        foreach ($this->resourceAllocations as $allocation) {
            if (!$allocation instanceof HardwareResourceAllocation) {
                throw new \InvalidArgumentException('Invalid resource allocation supplied to the validation context.');
            }
        }
    }

    public function getProjectReference(): string
    {
        return $this->projectReference;
    }

    public function getHardwareModel(): HardwareModel
    {
        return $this->hardwareModel;
    }

    /**
     * @return list<HardwareComponentSelection>
     */
    public function getComponentSelections(): array
    {
        return $this->componentSelections;
    }

    /**
     * @return list<HardwarePinSelection>
     */
    public function getPinSelections(): array
    {
        return $this->pinSelections;
    }

    /**
     * @return list<HardwareResourceAllocation>
     */
    public function getResourceAllocations(): array
    {
        return $this->resourceAllocations;
    }
}
