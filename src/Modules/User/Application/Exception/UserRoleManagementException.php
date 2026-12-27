<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Exception;

use RuntimeException;

/**
 * Represents an unsuccessful or unauthorized user-role modification.
 */
final class UserRoleManagementException extends RuntimeException
{
}
