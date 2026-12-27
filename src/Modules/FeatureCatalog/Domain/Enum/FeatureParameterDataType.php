<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Enum;

/**
 * Defines the supported data types for feature configuration parameters.
 *
 * These types describe the values that ProjectConfiguration must validate
 * when users configure a feature for a particular project.
 */
enum FeatureParameterDataType: string
{
    /**
     * A text value.
     */
    case STRING = 'string';

    /**
     * A whole number.
     */
    case INTEGER = 'integer';

    /**
     * A numeric value that may contain a fractional part.
     */
    case DECIMAL = 'decimal';

    /**
     * A true or false value.
     */
    case BOOLEAN = 'boolean';

    /**
     * An HTTP or HTTPS URL.
     */
    case URL = 'url';

    /**
     * A value selected from a predefined list.
     */
    case ENUM = 'enum';

    /**
     * A structured JSON-compatible array.
     */
    case JSON = 'json';

    /**
     * Indicates whether this type accepts numeric values.
     */
    public function isNumeric(): bool
    {
        return $this === self::INTEGER || $this === self::DECIMAL;
    }

    /**
     * Indicates whether this type accepts textual values.
     */
    public function isTextual(): bool
    {
        return $this === self::STRING || $this === self::URL;
    }
}
