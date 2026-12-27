<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Exception;

use RuntimeException;

/**
 * Represents an application-level email-change failure.
 *
 * The optional field property allows the presentation layer to associate
 * an error with a specific form field.
 */
final class EmailChangeException extends RuntimeException
{
    public function __construct(string $message, private readonly ?string $field = null, ?\Throwable $previous = null,) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Returns the form field associated with this exception, if any.
     */
    public function getField(): ?string
    {
        return $this->field;
    }
}
