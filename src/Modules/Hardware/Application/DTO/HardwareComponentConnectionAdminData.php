<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\DTO;

use App\Modules\Hardware\Domain\Entity\HardwareComponent;
use App\Modules\Hardware\Domain\Entity\HardwareComponentConnection;
use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Enum\HardwareConnectionType;

/**
 * Transfers hardware component connection administration data.
 */
final class HardwareComponentConnectionAdminData
{
    public ?HardwareComponent $component = null;

    public ?HardwareModel $hardwareModel = null;

    public ?HardwareInterface $hardwareInterface = null;

    public ?HardwareConnectionType $connectionType = null;

    /**
     * @var array
     */
    public array $signals = [];

    public bool $requiresPhysicalPins = false;

    public bool $active = true;

    public ?string $notes = null;

    /**
     * Creates an administration DTO from an existing connection.
     */
    public static function fromEntity(
        HardwareComponentConnection $connection
    ): self {
        $data = new self();

        $data->component = $connection->getComponent();
        $data->hardwareModel = $connection->getHardwareModel();
        $data->hardwareInterface = $connection->getInterface();
        $data->connectionType = $connection->getConnectionType();
        $data->signals = $connection->getSignals();
        $data->requiresPhysicalPins = $connection->requiresPhysicalPins();
        $data->active = $connection->isActive();
        $data->notes = $connection->getNotes();

        return $data;
    }
}
