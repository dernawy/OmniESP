<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\ValueObject;

use InvalidArgumentException;
use JsonException;

/**
 * Immutable, canonical snapshot of all inputs used for firmware generation.
 */
final readonly class FirmwareGenerationSnapshot
{
    private const MAX_DEPTH = 16;
    private const MAX_SIZE = 1_048_576;

    /**
     * @var array<string, mixed>
     */
    private array $data;

    private string $canonicalJson;

    private string $checksum;

    /**
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException When snapshot data is invalid.
     */
    public function __construct(array $data)
    {
        if ($data === []) {
            throw new InvalidArgumentException('Firmware generation snapshot cannot be empty.');
        }

        self::assertJsonCompatible($data, 0);

        try {
            $json = json_encode(self::sortRecursively($data), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
        }
        catch (JsonException $exception) {
            throw new InvalidArgumentException('Firmware generation snapshot cannot be encoded as JSON.', previous: $exception);
        }

        if (strlen($json) > self::MAX_SIZE) {
            throw new InvalidArgumentException('Firmware generation snapshot exceeds the maximum size of 1 MiB.');
        }

        $this->data = self::sortRecursively($data);
        $this->canonicalJson = $json;
        $this->checksum = hash('sha256', $json);
    }

    /**
     * Returns the snapshot data.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    public function toCanonicalJson(): string
    {
        return $this->canonicalJson;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function hasSameContent(self $other): bool
    {
        return hash_equals($this->checksum, $other->checksum);
    }

    /**
     * Ensures all values are JSON-compatible and bounded.
     *
     * @param mixed $value
     */
    private static function assertJsonCompatible(mixed $value, int $depth): void {

        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('Firmware generation snapshot exceeds the maximum nesting depth.');
        }

        if ($value === null || is_string($value) || is_bool($value) || is_int($value)) {
            return;
        }

        if (is_float($value)) {
            if (!is_finite($value)) {
                throw new InvalidArgumentException('Firmware generation snapshot cannot contain non-finite numbers.');
            }

            return;
        }

        if (!is_array($value)) {
            throw new InvalidArgumentException('Firmware generation snapshot contains an unsupported value.');
        }

        foreach ($value as $key => $child) {
            if (!is_int($key) && !is_string($key)) {
                throw new InvalidArgumentException('Firmware generation snapshot contains an invalid array key.');
            }

            if (is_string($key) && preg_match('//u', $key) !== 1) {
                throw new InvalidArgumentException('Firmware generation snapshot contains an invalid UTF-8 key.');
            }

            self::assertJsonCompatible($child, $depth + 1);
        }
    }

    /**
     * Sorts associative arrays recursively for deterministic checksums.
     *
     * @param array<mixed> $data
     * @return array<mixed>
     */
    private static function sortRecursively(array $data): array
    {
        if (!array_is_list($data)) {
            ksort($data, SORT_STRING);
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::sortRecursively($value);
            }
        }

        return $data;
    }
}
