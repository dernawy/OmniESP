<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Application\Contract;

/**
 * Defines transactional execution for Firmware application operations.
 */
interface FirmwareTransactionInterface
{
    /**
     * Executes an operation inside a database transaction.
     *
     * The transaction is committed when the operation succeeds and rolled
     * back when it throws an exception.
     *
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function transactional(callable $operation): mixed;
}
