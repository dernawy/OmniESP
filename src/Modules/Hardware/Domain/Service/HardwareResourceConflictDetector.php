<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Service;

use App\Modules\Hardware\Domain\Entity\HardwareResource;
use App\Modules\Hardware\Domain\Entity\HardwareResourceAllocation;
use App\Modules\Hardware\Domain\Enum\HardwareResourceAllocationStatus;
use App\Modules\Hardware\Domain\Enum\HardwareResourceSharingPolicy;
use InvalidArgumentException;

/**
 * Detects resource-allocation conflicts without accessing the database.
 *
 * Keeping this service independent of Doctrine makes the conflict rules
 * reusable in project validation, configuration wizards and automated tests.
 *
 * The caller is responsible for retrieving the existing allocations and
 * for persisting an accepted allocation inside a safe transaction.
 */
final class HardwareResourceConflictDetector
{
    /**
     * Checks whether a proposed allocation conflicts with existing allocations.
     *
     * Only allocations in the ALLOCATED state consume resources. Proposed,
     * released and rejected allocations do not count as active reservations.
     *
     * @param list<HardwareResourceAllocation> $existingAllocations
     *
     * @return list<string> Human-readable conflict descriptions.
     */
    public function detectConflicts(HardwareResource $resource, int $requestedQuantity, ?string $sharingKey, array $existingAllocations,): array {

        if ($requestedQuantity < 1) {
            throw new InvalidArgumentException('The requested resource quantity must be greater than zero.');
        }

        if (!$resource->isActive()) {
            return ['The requested hardware resource is inactive.'];
        }

        $sharingKey = $sharingKey !== null ? trim($sharingKey) : null;

        $sharingKey = $sharingKey === '' ? null : $sharingKey;

        $activeAllocations = [];

        foreach ($existingAllocations as $allocation) {
            if (!$allocation instanceof HardwareResourceAllocation) {
                throw new InvalidArgumentException('Every existing allocation must be a HardwareResourceAllocation instance.');
            }

            if ($allocation->getResource()->getId() === $resource->getId() && $allocation->getStatus() === HardwareResourceAllocationStatus::ALLOCATED) {
                $activeAllocations[] = $allocation;
            }
        }

        $policy = $resource->getSharingPolicy();

        return match ($policy) {

            HardwareResourceSharingPolicy::EXCLUSIVE =>
            $this->checkExclusive($activeAllocations),

            HardwareResourceSharingPolicy::SHARED_COMPATIBLE =>
            $this->checkCompatibleSharing($activeAllocations, $sharingKey),

            HardwareResourceSharingPolicy::CAPACITY_LIMITED =>
            $this->checkCapacity($resource, $activeAllocations, $requestedQuantity),

            HardwareResourceSharingPolicy::NON_EXCLUSIVE => [],
        };
    }

    /**
     * Rejects a second active consumer of an exclusive resource.
     *
     * @param list<HardwareResourceAllocation> $activeAllocations
     * @return list<string>
     */
    private function checkExclusive(array $activeAllocations): array
    {
        if ($activeAllocations === []) {
            return [];
        }

        return ['This resource is exclusive and is already allocated to another component.',];
    }

    /**
     * Allows sharing only when every existing allocation and the requested
     * allocation use the same non-empty compatibility key.
     *
     * For example, multiple I²C devices may share the same bus when their
     * electrical configuration and addressing rules are compatible.
     *
     * @param list<HardwareResourceAllocation> $activeAllocations
     * @return list<string>
     */
    private function checkCompatibleSharing(array $activeAllocations, ?string $sharingKey,): array {

        if ($activeAllocations === []) {
            return [];
        }

        if ($sharingKey === null) {
            return ['This resource requires a compatibility key before it can be shared.',];
        }

        foreach ($activeAllocations as $allocation) {
            if ($allocation->getSharingKey() !== $sharingKey) {
                return ['This resource is already shared using a different compatibility key.',];
            }
        }

        return [];
    }

    /**
     * Checks that the requested quantity does not exceed the resource capacity.
     *
     * @param list<HardwareResourceAllocation> $activeAllocations
     * @return list<string>
     */
    private function checkCapacity(HardwareResource $resource, array $activeAllocations, int $requestedQuantity,): array {

        $capacity = $resource->getCapacity();

        if ($capacity === null) {
            return ['The capacity-limited resource has no configured capacity.',];
        }

        $allocatedQuantity = 0;

        foreach ($activeAllocations as $allocation) {
            $allocatedQuantity += $allocation->getQuantity();
        }

        $remainingCapacity = $capacity - $allocatedQuantity;

        if ($requestedQuantity > $remainingCapacity) {
            return [sprintf('Insufficient resource capacity: requested %d, available %d, total capacity %d.', $requestedQuantity, max(0, $remainingCapacity), $capacity),];
        }

        return [];
    }
}
