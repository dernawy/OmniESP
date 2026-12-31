<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Service;

use InvalidArgumentException;

final class FirmwarePartitionTableParser
{
    private const MAX_PARTITIONS = 95;

    private const APP_SUBTYPES = [
        'factory',
        'test',
        'ota_0', 'ota_1', 'ota_2', 'ota_3',
        'ota_4', 'ota_5', 'ota_6', 'ota_7',
        'ota_8', 'ota_9', 'ota_10', 'ota_11',
        'ota_12', 'ota_13', 'ota_14', 'ota_15',
    ];

    private const DATA_SUBTYPES = [
        'ota',
        'phy',
        'nvs',
        'coredump',
        'nvs_keys',
        'efuse',
        'undefined',
        'esphttpd',
        'fat',
        'spiffs',
        'littlefs',
        'tee_ota',
    ];

    /**
     * @return list<array{
     *     line: int,
     *     name: string,
     *     type: string,
     *     subtype: string,
     *     offset: ?int,
     *     size: int,
     *     flags: list<string>
     * }>
     */
    public function parse(string $csv): array
    {
        if ($csv === '' || strlen($csv) > 131072) {
            throw new InvalidArgumentException('The partition CSV must contain between 1 byte and 128 KiB.',);
        }

        if (str_contains($csv, "\0") || preg_match('//u', $csv) !== 1) {
            throw new InvalidArgumentException('The partition CSV must be valid UTF-8 without null bytes.',);
        }

        // Accept a UTF-8 BOM, but do not preserve it in the normalized output.
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;

        $partitions = [];
        $names = [];

        foreach (preg_split('/\r\n|\n|\r/', $csv) ?: [] as $index => $line) {

            $lineNumber = $index + 1;
            $line = trim($line);

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            try {
                $columns = str_getcsv($line, ',', '"', '\\');
            }
            catch (\Throwable $exception) {

                throw new InvalidArgumentException(sprintf('Invalid CSV syntax on line %d.', $lineNumber), 0, $exception,);
            }

            if (!is_array($columns) || count($columns) < 5 || count($columns) > 6) {
                throw new InvalidArgumentException(sprintf('Line %d must contain five or six CSV columns.', $lineNumber,),);
            }

            $columns = array_map(static fn (mixed $value): string => is_string($value) ? trim($value) : '', $columns,);

            [$name, $type, $subtype, $offset, $size] = $columns;
            $flags = $columns[5] ?? '';

            if ($name === '' || strlen($name) > 16 || preg_match('/^[A-Za-z0-9._-]+$/D', $name) !== 1) {
                throw new InvalidArgumentException(sprintf('Partition name on line %d is invalid.', $lineNumber),);
            }

            $nameKey = strtolower($name);

            if (isset($names[$nameKey])) {
                throw new InvalidArgumentException(sprintf('Partition name "%s" is duplicated on line %d.', $name, $lineNumber),);
            }

            $names[$nameKey] = true;

            $type = strtolower($type);
            $subtype = strtolower($subtype);

            if (!in_array($type, ['app', 'data'], true)) {
                throw new InvalidArgumentException(sprintf('Partition "%s" on line %d has an unsupported type. Use app or data.', $name, $lineNumber,),);
            }

            $allowedSubtypes = $type === 'app' ? self::APP_SUBTYPES : self::DATA_SUBTYPES;

            if (!in_array($subtype, $allowedSubtypes, true) && !$this->isNumericSubtype($subtype)) {
                throw new InvalidArgumentException(sprintf('Partition "%s" on line %d has an unsupported %s subtype.', $name, $lineNumber, $type,),);
            }

            $parsedOffset = $offset === '' ? null : $this->parseInteger($offset, $lineNumber, 'offset');

            $parsedSize = $this->parseSize($size, $lineNumber);

            if ($parsedSize < 1) {
                throw new InvalidArgumentException(sprintf('Partition "%s" must have a positive size.', $name),);
            }

            $normalizedFlags = [];

            if ($flags !== '') {

                foreach (explode(',', $flags) as $flag) {

                    $flag = strtolower(trim($flag));

                    if ($flag !== 'encrypted') {
                        throw new InvalidArgumentException(sprintf('Partition "%s" on line %d has an unsupported flag "%s".', $name, $lineNumber, $flag,),);
                    }

                    if (in_array($flag, $normalizedFlags, true)) {
                        throw new InvalidArgumentException(sprintf('Partition "%s" repeats the "%s" flag.', $name, $flag,),);
                    }

                    $normalizedFlags[] = $flag;
                }
            }

            $partitions[] = [
                'line' => $lineNumber,
                'name' => $name,
                'type' => $type,
                'subtype' => $subtype,
                'offset' => $parsedOffset,
                'size' => $parsedSize,
                'flags' => $normalizedFlags,
            ];

            if (count($partitions) > self::MAX_PARTITIONS) {
                throw new InvalidArgumentException(sprintf('A partition table cannot contain more than %d entries.', self::MAX_PARTITIONS,),);
            }
        }

        if ($partitions === []) {
            throw new InvalidArgumentException('The partition CSV does not contain any partition definitions.',);
        }

        return $partitions;
    }

    private function isNumericSubtype(string $subtype): bool
    {
        return preg_match('/^(?:0x[0-9a-f]+|[0-9]+)$/iD', $subtype) === 1 && $this->parseInteger($subtype, 0, 'subtype') <= 255;
    }

    private function parseSize(string $value, int $line): int
    {
        if (preg_match('/^(0x[0-9a-f]+|[0-9]+)\s*([km]?)$/iD', trim($value), $matches) !== 1) {
            throw new InvalidArgumentException(sprintf('Partition size on line %d is invalid.', $line),);
        }

        $size = $this->parseInteger($matches[1], $line, 'size');
        $unit = strtoupper($matches[2] ?? '');

        $multiplier = match ($unit) {
            'K' => 1024,
            'M' => 1024 * 1024,
            default => 1,
        };

        if ($size > intdiv(PHP_INT_MAX, $multiplier)) {
            throw new InvalidArgumentException(sprintf('Partition size on line %d is too large.', $line),);
        }

        return $size * $multiplier;
    }

    private function parseInteger(string $value, int $line, string $field): int
    {
        $value = trim($value);

        if (preg_match('/^0x[0-9a-f]+$/iD', $value) === 1) {

            $digits = substr($value, 2);

            // Avoid integer overflow before converting hexadecimal input.
            if (strlen($digits) > strlen(dechex(PHP_INT_MAX))) {
                throw new InvalidArgumentException(sprintf('The %s on line %d is too large.', $field, $line),);
            }

            $result = hexdec($digits);

            if (!is_int($result) && $result > PHP_INT_MAX) {
                throw new InvalidArgumentException(sprintf('The %s on line %d is too large.', $field, $line),);
            }

            return (int) $result;
        }

        if (preg_match('/^[0-9]+$/D', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('The %s on line %d is invalid.', $field, $line),);
        }

        $normalized = ltrim($value, '0');

        if ($normalized === '') {
            return 0;
        }

        $maximum = (string) PHP_INT_MAX;

        if (strlen($normalized) > strlen($maximum) || (strlen($normalized) === strlen($maximum) && strcmp($normalized, $maximum) > 0)) {
            throw new InvalidArgumentException(sprintf('The %s on line %d is too large.', $field, $line),);
        }

        return (int) $normalized;
    }
}
