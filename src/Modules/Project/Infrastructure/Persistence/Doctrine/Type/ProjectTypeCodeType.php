<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Type;

use App\Modules\Project\Domain\ValueObject\ProjectTypeCode;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\StringType;
use InvalidArgumentException;

/**
 * Persists ProjectTypeCode value objects as normalized string codes.
 */
final class ProjectTypeCodeType extends StringType
{
    /**
     * Reconstructs a validated project type code from the database.
     */
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException(
                'A persisted project type code must be a non-null string.'
            );
        }

        return new ProjectTypeCode($value);
    }

    /**
     * Converts the value object into its normalized string representation.
     */
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): mixed
    {
        if (!$value instanceof ProjectTypeCode) {
            throw new InvalidArgumentException(
                'The project_type_code database type requires a ProjectTypeCode value object.'
            );
        }

        return $value->value();
    }
}
