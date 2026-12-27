<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Exception;

use RuntimeException;

/**
 * Represents an invalid or unsuccessful administrative account
 * status change.
 */
final class UserStatusChangeException extends RuntimeException
{
}
