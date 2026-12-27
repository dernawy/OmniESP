<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Type;

use App\Modules\Project\Domain\ValueObject\ProjectName;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\StringType;
use InvalidArgumentException;

/**
 * Persists ProjectName value objects as validated database strings.
 *
 * The value object remains responsible for enforcing its domain constraints
 * whenever Doctrine hydrates a value from the database.
 */

final class ProjectNameType extends StringType
{
    /**
     * Converts a database string into a ProjectName value object.
     *
     * @throws InvalidArgumentException When the stored value is invalid.
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        if ($value === null) {
            throw new InvalidArgumentException(
                'A persisted project name cannot be null.'
            );
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException(
                'A persisted project name must be a string.'
            );
        }

        return new ProjectName($value);
    }

    /**
     * Converts a ProjectName value object into its database representation.
     *
     * @throws InvalidArgumentException When the supplied value has an
     *                                  unexpected PHP type.
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): mixed
    {
        if (!$value instanceof ProjectName) {
            throw new InvalidArgumentException(
                'The project_name database type requires a ProjectName value object.'
            );
        }

        return $value->value();
    }
}
