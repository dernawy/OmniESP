<?php

declare(strict_types=1);

namespace App\Modules\Project\Application\Contract;

/**
 * Defines transaction management required by Project application services.
 *
 * Infrastructure provides the concrete implementation.
 */
interface ProjectTransactionInterface
{
    /**
     * Executes an operation inside a transaction.
     *
     * The transaction must roll back if the callback throws an exception.
     *
     * @template T
     *
     * @param callable(): T $operation Operation to execute.
     *
     * @return T The operation result.
     */
    public function transactional(callable $operation): mixed;
}

