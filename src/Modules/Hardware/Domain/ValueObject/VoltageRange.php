<?php


declare(strict_types=1);

namespace App\Modules\Hardware\Domain\ValueObject;

use InvalidArgumentException;

/**
 * Represents an immutable electrical voltage range.
 *
 * Voltage values are stored in millivolts (mV) to avoid floating-point
 * precision issues in electrical compatibility calculations.
 */
final readonly class VoltageRange
{
    /**
     * Creates a voltage range.
     *
     * @param int $minimumMillivolts Minimum permitted voltage, in mV.
     * @param int $maximumMillivolts Maximum permitted voltage, in mV.
     *
     * @throws InvalidArgumentException When the range is invalid.
     */
    public function __construct(private int $minimumMillivolts, private int $maximumMillivolts,) {
        if ($minimumMillivolts < 0) {
            throw new InvalidArgumentException('The minimum voltage cannot be negative.');
        }

        if ($maximumMillivolts < $minimumMillivolts) {
            throw new InvalidArgumentException('The maximum voltage must be greater than or equal to the minimum voltage.');
        }
    }

    /**
     * Returns the minimum voltage in millivolts.
     */
    public function getMinimumMillivolts(): int
    {
        return $this->minimumMillivolts;
    }

    /**
     * Returns the maximum voltage in millivolts.
     */
    public function getMaximumMillivolts(): int
    {
        return $this->maximumMillivolts;
    }

    /**
     * Determines whether a voltage falls within this range.
     */
    public function contains(int $voltageMillivolts): bool
    {
        return $voltageMillivolts >= $this->minimumMillivolts && $voltageMillivolts <= $this->maximumMillivolts;
    }

    /**
     * Determines whether another voltage range overlaps this range.
     */
    public function overlaps(self $other): bool
    {
        return $this->minimumMillivolts <= $other->maximumMillivolts && $other->minimumMillivolts <= $this->maximumMillivolts;
    }

    /**
     * Determines whether this range completely contains another range.
     */
    public function containsRange(self $other): bool
    {
        return $this->minimumMillivolts <= $other->minimumMillivolts && $this->maximumMillivolts >= $other->maximumMillivolts;
    }

    /**
     * Returns the voltage range as a structured array.
     *
     * Useful when serializing electrical specifications.
     *
     * @return array{minimumMillivolts: int, maximumMillivolts: int}
     */
    public function toArray(): array
    {
        return ['minimumMillivolts' => $this->minimumMillivolts, 'maximumMillivolts' => $this->maximumMillivolts,];
    }
}
