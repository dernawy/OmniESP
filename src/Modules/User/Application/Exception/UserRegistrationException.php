<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Exception;

use RuntimeException;

/**
 * Represents a business-level error occurring during user registration.
 *
 * This exception allows the presentation layer to distinguish registration
 * conflicts from unexpected infrastructure or application failures.
 *
 * Examples include an already registered email address or username.
 */
final class UserRegistrationException extends RuntimeException
{
    /**
     * Constructs a registration exception.
     *
     * @param string $message Human-readable error description.
     * @param string|null $field Form field associated with the error.
     * @param \Throwable|null $previous Previous exception, when applicable.
     */
    public function __construct(string $message, private readonly ?string $field = null, ?\Throwable $previous = null) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Returns the form field associated with this registration error.
     *
     * @return string|null Field name, or null for a general form error.
     */
    public function getField(): ?string
    {
        return $this->field;
    }
}
