<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Type;

use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\JsonType;
use InvalidArgumentException;

/**
 * Persists ProjectMetadata as JSON while retaining domain validation.
 */
final class ProjectMetadataType extends JsonType
{
    /**
     * Reconstructs validated metadata from decoded JSON data.
     *
     * @throws InvalidArgumentException When the stored JSON is not an array.
     * @throws ConversionException
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        $decoded = parent::convertToPHPValue($value, $platform);

        if (!is_array($decoded)) {
            throw new InvalidArgumentException('Persisted project metadata must decode to an array.');
        }

        return new ProjectMetadata($decoded);
    }

    /**
     * Converts project metadata into its database JSON representation.
     *
     * @param mixed $value The ProjectMetadata value or null.
     *
     * @throws \InvalidArgumentException When the supplied value is invalid.
     * @throws \JsonException
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string {

        if ($value === null) {
            return null;
        }

        if (!$value instanceof ProjectMetadata) {
            throw new \InvalidArgumentException(sprintf('Expected an instance of %s, got %s.', ProjectMetadata::class, get_debug_type($value)));
        }

        return json_encode($value->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
