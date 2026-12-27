<?php

declare(strict_types=1);

namespace App\Tests\Modules\Hardware\Unit\Domain\Service;

use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwareResource;
use App\Modules\Hardware\Domain\Entity\HardwareResourceAllocation;
use App\Modules\Hardware\Domain\Enum\HardwarePlatformType;
use App\Modules\Hardware\Domain\Enum\HardwareResourceSharingPolicy;
use App\Modules\Hardware\Domain\Enum\HardwareResourceType;
use App\Modules\Hardware\Domain\Enum\HardwareSupportLevel;
use App\Modules\Hardware\Domain\Service\HardwareResourceConflictDetector;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class HardwareResourceConflictDetectorTest extends TestCase
{
    private HardwareResourceConflictDetector $detector;

    protected function setUp(): void
    {
        $this->detector = new HardwareResourceConflictDetector();
    }

    public function testExclusiveResourceAllowsFirstAllocation(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::EXCLUSIVE,
        );

        self::assertSame(
            [],
            $this->detector->detectConflicts($resource, 1, null, []),
        );
    }

    public function testExclusiveResourceRejectsSecondAllocation(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::EXCLUSIVE,
        );

        $existing = $this->createAllocatedAllocation(
            $resource,
            'project-1',
            'consumer-1',
        );

        self::assertNotEmpty(
            $this->detector->detectConflicts(
                $resource,
                1,
                null,
                [$existing],
            ),
        );
    }

    public function testNonExclusiveResourceAllowsMultipleAllocations(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::NON_EXCLUSIVE,
        );

        $existing = $this->createAllocatedAllocation(
            $resource,
            'project-1',
            'consumer-1',
        );

        self::assertSame(
            [],
            $this->detector->detectConflicts(
                $resource,
                1,
                null,
                [$existing],
            ),
        );
    }

    public function testSharedCompatibleResourceRequiresMatchingKey(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::SHARED_COMPATIBLE,
        );

        $existing = $this->createAllocatedAllocation(
            $resource,
            'project-1',
            'consumer-1',
            sharingKey: 'i2c-bus-0',
        );

        self::assertSame(
            [],
            $this->detector->detectConflicts(
                $resource,
                1,
                'i2c-bus-0',
                [$existing],
            ),
        );

        self::assertNotEmpty(
            $this->detector->detectConflicts(
                $resource,
                1,
                'i2c-bus-1',
                [$existing],
            ),
        );
    }

    public function testSharedCompatibleResourceRejectsMissingKeyWhenAlreadyAllocated(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::SHARED_COMPATIBLE,
        );

        $existing = $this->createAllocatedAllocation(
            $resource,
            'project-1',
            'consumer-1',
            sharingKey: 'i2c-bus-0',
        );

        self::assertNotEmpty(
            $this->detector->detectConflicts(
                $resource,
                1,
                null,
                [$existing],
            ),
        );
    }

    public function testCapacityLimitedResourceAllowsAllocationWithinCapacity(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::CAPACITY_LIMITED,
            capacity: 4,
        );

        $existing = $this->createAllocatedAllocation(
            $resource,
            'project-1',
            'consumer-1',
            quantity: 2,
        );

        self::assertSame(
            [],
            $this->detector->detectConflicts(
                $resource,
                2,
                null,
                [$existing],
            ),
        );
    }

    public function testCapacityLimitedResourceRejectsAllocationAboveCapacity(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::CAPACITY_LIMITED,
            capacity: 4,
        );

        $existing = $this->createAllocatedAllocation(
            $resource,
            'project-1',
            'consumer-1',
            quantity: 3,
        );

        self::assertNotEmpty(
            $this->detector->detectConflicts(
                $resource,
                2,
                null,
                [$existing],
            ),
        );
    }

    public function testProposedAllocationsDoNotConsumeResourceCapacity(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::CAPACITY_LIMITED,
            capacity: 2,
        );

        $proposed = new HardwareResourceAllocation(
            $resource,
            'project-1',
            'consumer-1',
            2,
        );

        self::assertSame(
            [],
            $this->detector->detectConflicts(
                $resource,
                2,
                null,
                [$proposed],
            ),
        );
    }

    public function testReleasedAllocationsDoNotConsumeResourceCapacity(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::CAPACITY_LIMITED,
            capacity: 2,
        );

        $released = $this->createAllocatedAllocation(
            $resource,
            'project-1',
            'consumer-1',
            quantity: 2,
        );
        $released->release('No longer required');

        self::assertSame(
            [],
            $this->detector->detectConflicts(
                $resource,
                2,
                null,
                [$released],
            ),
        );
    }

    public function testIgnoresAllocationsForAnotherResource(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::EXCLUSIVE,
        );

        $otherResource = $this->createResource(
            HardwareResourceSharingPolicy::EXCLUSIVE,
        );

        $existing = $this->createAllocatedAllocation(
            $otherResource,
            'project-1',
            'consumer-1',
        );

        self::assertSame(
            [],
            $this->detector->detectConflicts(
                $resource,
                1,
                null,
                [$existing],
            ),
        );
    }

    public function testRejectsRequestedQuantityBelowOne(): void
    {
        $resource = $this->createResource(
            HardwareResourceSharingPolicy::NON_EXCLUSIVE,
        );

        $this->expectException(InvalidArgumentException::class);

        $this->detector->detectConflicts($resource, 0, null, []);
    }

    private function createResource(
        HardwareResourceSharingPolicy $policy,
        ?int $capacity = null,
    ): HardwareResource {
        $model = $this->createHardwareModel();

        return new HardwareResource(
            $model,
            'RESOURCE_' . strtoupper(str_replace(['-', '.'], '_', uniqid('', true))),
            'TEST_RESOURCE',
            HardwareResourceType::TIMER,
            $policy,
            capacity: $capacity,
        );
    }

    private function createAllocatedAllocation(
        HardwareResource $resource,
        string $projectReference,
        string $consumerReference,
        int $quantity = 1,
        ?string $sharingKey = null,
    ): HardwareResourceAllocation {
        $allocation = new HardwareResourceAllocation(
            $resource,
            $projectReference,
            $consumerReference,
            $quantity,
            $sharingKey,
        );

        $allocation->allocate();

        return $allocation;
    }

    private function createHardwareModel(): HardwareModel
    {
        return new HardwareModel(
            new HardwareManufacturer('espressif', 'Espressif'),
            new HardwareFamily(
                'esp32',
                'ESP32',
                HardwarePlatformType::MICROCONTROLLER,
            ),
            'ESP32',
            'ESP32 Board',
            HardwareSupportLevel::SUPPORTED,
        );
    }
}
