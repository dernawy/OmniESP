<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Type;

use App\Modules\Project\Domain\ValueObject\ProjectRevisionSnapshot;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Exception\SerializationFailed;
use Doctrine\DBAL\Types\JsonType;
use InvalidArgumentException;

/**
 * Persists immutable project revision snapshots as JSON.
 *
 * Reconstructing the value object re-applies its schema, nesting-depth,
 * JSON-compatibility, and maximum-size validation.
 */

final class ProjectRevisionSnapshotType extends JsonType
{
    /**
     * Reconstructs a validated snapshot from decoded JSON data.
     * @throws ConversionException
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        $decoded = parent::convertToPHPValue($value, $platform);

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('A persisted project revision snapshot must decode to an array.');
        }

        return ProjectRevisionSnapshot::fromArray($decoded);
    }

    /**
     * Converts a revision snapshot into its database JSON representation.
     *
     * @param mixed $value The ProjectRevisionSnapshot value or null.
     *
     * @throws \InvalidArgumentException When the supplied value is invalid.
     * @throws \JsonException
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string {

        if ($value === null) {
            return null;
        }

        if (!$value instanceof ProjectRevisionSnapshot) {
            throw new \InvalidArgumentException(sprintf('Expected an instance of %s, got %s.', ProjectRevisionSnapshot::class, get_debug_type($value)));
        }

        return json_encode($value->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
