<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Type;

use App\Modules\Project\Domain\ValueObject\ProjectRevisionChangeData;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\ConversionException;
use Doctrine\DBAL\Types\Exception\SerializationFailed;
use Doctrine\DBAL\Types\JsonType;
use InvalidArgumentException;

/**
 * Persists revision before-and-after data as validated JSON.
 *
 * Both nullable values are retained independently. An empty array therefore
 * remains distinct from null.
 */
final class ProjectRevisionChangeDataType extends JsonType
{
    /**
     * Reconstructs immutable before-and-after data from decoded JSON.
     * @throws ConversionException
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        $decoded = parent::convertToPHPValue($value, $platform);

        if (!is_array($decoded) || !array_key_exists('before', $decoded) || !array_key_exists('after', $decoded) || ($decoded['before'] !== null && !is_array($decoded['before'])) || ($decoded['after'] !== null && !is_array($decoded['after']))) {
            throw new InvalidArgumentException('Persisted revision change data must contain nullable before and after arrays.');
        }

        return new ProjectRevisionChangeData($decoded['before'], $decoded['after']);
    }

    /**
     * Converts revision change data into its database JSON representation.
     *
     * @param mixed $value The ProjectRevisionChangeData value or null.
     *
     * @throws \InvalidArgumentException When the supplied value is invalid.
     * @throws \JsonException
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string {

        if ($value === null) {
            return null;
        }

        if (!$value instanceof ProjectRevisionChangeData) {
            throw new \InvalidArgumentException(sprintf('Expected an instance of %s, got %s.', ProjectRevisionChangeData::class, get_debug_type($value)));
        }

        return json_encode($value->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
