<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use InvalidArgumentException;

final readonly class FirmwarePartitionTableValidator
{
    private const PARTITION_TABLE_END = 0x9000;
    private const APP_OFFSET_ALIGNMENT = 0x10000;
    private const DATA_OFFSET_ALIGNMENT = 0x1000;
    private const SIZE_ALIGNMENT = 0x1000;

    public function __construct(private FirmwarePartitionTableParser $parser,) {
    }

    /**
     * @return array{
     *     partitions: list<array{
     *         line: int,
     *         name: string,
     *         type: string,
     *         subtype: string,
     *         offset: int,
     *         size: int,
     *         end: int,
     *         flags: list<string>
     *     }>,
     *     normalizedCsv: string,
     *     flashCapacityBytes: int,
     *     maximumApplicationPartitionBytes: int
     * }
     */
    public function validate(string $csv, int $flashCapacityMb): array
    {
        if ($flashCapacityMb < 1) {
            throw new InvalidArgumentException('The physical flash capacity must be at least 1 MB.',);
        }

        if ($flashCapacityMb > intdiv(PHP_INT_MAX, 1024 * 1024)) {
            throw new InvalidArgumentException('The physical flash capacity is too large.',);
        }

        $flashCapacityBytes = $flashCapacityMb * 1024 * 1024;
        $parsed = $this->parser->parse($csv);

        $partitions = [];
        $cursor = self::PARTITION_TABLE_END;
        $maximumApplicationPartitionBytes = 0;
        $hasApplicationPartition = false;

        foreach ($parsed as $partition) {

            $alignment = $partition['type'] === 'app' ? self::APP_OFFSET_ALIGNMENT : self::DATA_OFFSET_ALIGNMENT;

            if ($partition['size'] % self::SIZE_ALIGNMENT !== 0) {
                throw new InvalidArgumentException(sprintf('Partition "%s" on line %d has a size that is not aligned to 0x1000 bytes.', $partition['name'], $partition['line'],),);
            }

            $offset = $partition['offset'] ?? $this->alignUp($cursor, $alignment);

            if ($offset < self::PARTITION_TABLE_END) {
                throw new InvalidArgumentException(sprintf('Partition "%s" overlaps the reserved bootloader/partition-table area.', $partition['name'],),);
            }

            if ($offset % $alignment !== 0) {
                throw new InvalidArgumentException(sprintf('Partition "%s" must start at an address aligned to 0x%X bytes.', $partition['name'], $alignment,),);
            }

            if ($offset > PHP_INT_MAX - $partition['size']) {
                throw new InvalidArgumentException(sprintf('Partition "%s" has an address range that overflows.', $partition['name']),);
            }

            $end = $offset + $partition['size'];

            if ($end > $flashCapacityBytes) {
                throw new InvalidArgumentException(sprintf('Partition "%s" ends at 0x%X, beyond the selected %d MB physical flash capacity.', $partition['name'], $end, $flashCapacityMb,),);
            }

            if ($partition['type'] === 'app') {
                $hasApplicationPartition = true;$maximumApplicationPartitionBytes = max($maximumApplicationPartitionBytes, $partition['size'],);
            }

            $partitions[] = [...$partition, 'offset' => $offset, 'end' => $end,];

            $cursor = max($cursor, $end);
        }

        if (!$hasApplicationPartition) {
            throw new InvalidArgumentException('The partition table must contain at least one application partition.',);
        }

        $byAddress = $partitions;

        usort($byAddress, static fn (array $left, array $right): int => $left['offset'] <=> $right['offset'],);

        $previous = null;

        foreach ($byAddress as $partition) {

            if ($previous !== null && $partition['offset'] < $previous['end']) {

                throw new InvalidArgumentException(sprintf('Partition "%s" overlaps partition "%s".', $partition['name'], $previous['name'],),);
            }

            $previous = $partition;
        }

        $normalizedLines = [
            '# Name, Type, SubType, Offset, Size, Flags',
        ];

        foreach ($partitions as $partition) {

            $normalizedLines[] = implode(',', [
                $partition['name'],
                $partition['type'],
                $partition['subtype'],
                sprintf('0x%X', $partition['offset']),
                sprintf('0x%X', $partition['size']),
                implode(',', $partition['flags']),
            ]);
        }

        return [
            'partitions' => $partitions,
            'normalizedCsv' => implode("\n", $normalizedLines) . "\n",
            'flashCapacityBytes' => $flashCapacityBytes,
            'maximumApplicationPartitionBytes' => $maximumApplicationPartitionBytes,
        ];
    }

    private function alignUp(int $value, int $alignment): int
    {
        $remainder = $value % $alignment;

        if ($remainder === 0) {
            return $value;
        }

        $increment = $alignment - $remainder;

        if ($value > PHP_INT_MAX - $increment) {
            throw new InvalidArgumentException('The automatically calculated partition offset is too large.',);
        }

        return $value + $increment;
    }
}
