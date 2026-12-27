<?php

declare(strict_types=1);

namespace App\Tests\Modules\Hardware\Unit\Domain\ValueObject;

use App\Modules\Hardware\Domain\ValueObject\VoltageRange;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class VoltageRangeTest extends TestCase
{
    public function testCreatesValidVoltageRange(): void
    {
        $range = new VoltageRange(1800, 3300);

        self::assertSame(1800, $range->getMinimumMillivolts());
        self::assertSame(3300, $range->getMaximumMillivolts());
    }

    public function testRejectsNegativeMinimumVoltage(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new VoltageRange(-1, 3300);
    }

    public function testRejectsMaximumBelowMinimum(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new VoltageRange(3300, 1800);
    }

    public function testContainsVoltageAtBothBoundaries(): void
    {
        $range = new VoltageRange(1800, 3300);

        self::assertTrue($range->contains(1800));
        self::assertTrue($range->contains(3300));
        self::assertFalse($range->contains(1799));
        self::assertFalse($range->contains(3301));
    }

    public function testDetectsOverlappingRanges(): void
    {
        $range = new VoltageRange(1800, 3300);

        self::assertTrue($range->overlaps(new VoltageRange(3000, 5000)));
        self::assertTrue($range->overlaps(new VoltageRange(3300, 5000)));
        self::assertFalse($range->overlaps(new VoltageRange(3400, 5000)));
    }

    public function testDetectsWhetherItContainsAnotherRange(): void
    {
        $range = new VoltageRange(1800, 5000);

        self::assertTrue($range->containsRange(new VoltageRange(3300, 5000)));
        self::assertFalse($range->containsRange(new VoltageRange(1700, 3300)));
        self::assertFalse($range->containsRange(new VoltageRange(3300, 5100)));
    }

    public function testSerializesRangeToArray(): void
    {
        $range = new VoltageRange(1800, 3300);

        self::assertSame([
            'minimumMillivolts' => 1800,
            'maximumMillivolts' => 3300,
        ], $range->toArray());
    }
}
