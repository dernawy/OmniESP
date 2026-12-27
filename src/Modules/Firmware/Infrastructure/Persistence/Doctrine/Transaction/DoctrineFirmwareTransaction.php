<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Persistence\Doctrine\Transaction;

use App\Modules\Firmware\Application\Contract\FirmwareTransactionInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Executes Firmware application operations using Doctrine transactions.
 */
final readonly class DoctrineFirmwareTransaction implements FirmwareTransactionInterface
{
    public function __construct(private EntityManagerInterface $entityManager,) {
    }

    public function transactional(callable $operation): mixed
    {
        return $this->entityManager->wrapInTransaction(static fn () => $operation());
    }
}
