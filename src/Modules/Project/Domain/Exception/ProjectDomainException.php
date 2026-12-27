<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Exception;

use DomainException;

/**
 * Represents a business-rule violation in the Project module.
 *
 * This exception is used when an operation would violate project lifecycle,
 * draft ownership, or project structure invariants.
 */
final class ProjectDomainException extends DomainException
{
}
