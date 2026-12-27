<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Type;

use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\StringType;
use InvalidArgumentException;

/**
 * Persists ProjectDescription value objects as nullable database strings.
 *
 * An empty description is represented by SQL NULL, then reconstructed as
 * ProjectDescription(null), preserving the domain property's object type.
 */
final class ProjectDescriptionType extends StringType
{
    /**
     * Reconstructs a ProjectDescription from its stored string.
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        if ($value !== null && !is_string($value)) {
            throw new InvalidArgumentException(
                'A persisted project description must be a string or null.'
            );
        }

        return new ProjectDescription($value);
    }

    /**
     * Converts the value object into a nullable database string.
     *
     * @throws InvalidArgumentException When the supplied value is not a
     *                                  ProjectDescription instance.
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): mixed
    {
        if (!$value instanceof ProjectDescription) {
            throw new InvalidArgumentException(
                'The project_description database type requires a ProjectDescription value object.'
            );
        }

        return $value->value();
    }
}
