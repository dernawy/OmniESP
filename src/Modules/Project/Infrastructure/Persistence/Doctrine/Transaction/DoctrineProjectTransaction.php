<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Persistence\Doctrine\Transaction;

use App\Modules\Project\Application\Contract\ProjectTransactionInterface;
use Doctrine\DBAL\Connection;

/**
 * Doctrine DBAL implementation of the project transaction contract.
 *
 * This adapter keeps transaction management outside the domain model
 * and allows application services to execute multiple persistence
 * operations atomically.
 */
final readonly class DoctrineProjectTransaction implements ProjectTransactionInterface
{
    /**
     * Initializes the transaction adapter.
     *
     * @param Connection $connection Doctrine DBAL connection.
     */
    public function __construct(private Connection $connection,) {
    }

    /**
     * Executes an operation inside a database transaction.
     *
     * The transaction is committed when the callback completes successfully.
     * If the callback throws an exception, the transaction is rolled back
     * and the original exception is propagated.
     *
     * Nested transaction behavior follows Doctrine DBAL's configured
     * transaction nesting and savepoint handling.
     *
     * @template T
     *
     * @param callable(): T $operation Operation to execute.
     *
     * @return T The callback result.
     *
     * @throws \Throwable If the operation fails.
     */
    public function transactional(callable $operation): mixed
    {
        return $this->connection->transactional(static fn (Connection $connection): mixed => $operation());
    }
}
