<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Repository;

use App\Modules\Hardware\Domain\Entity\HardwareComponentConnection;

interface HardwareComponentConnectionRepositoryInterface extends HardwareRecordRepositoryInterface
{

    /**
     * Retrieves all hardware component connections.
     *
     * Both active and inactive records are included so administrators
     * can inspect and manage the complete connection catalog.
     *
     * @return list<HardwareComponentConnection>
     */
    public function findAll(): array;
}
