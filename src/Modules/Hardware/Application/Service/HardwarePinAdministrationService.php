<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service;

use App\Modules\Hardware\Application\DTO\HardwarePinAdminData;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Repository\HardwarePinRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

final readonly class HardwarePinAdministrationService
{
    public function __construct(private HardwarePinRepositoryInterface $repository, private EntityManagerInterface $entityManager,) {
    }

    public function create(HardwarePinAdminData $data): HardwarePin
    {
        if ($data->hardwareModel === null) {
            throw new InvalidArgumentException('A hardware model is required.');
        }

        $pin = new HardwarePin(
            $data->hardwareModel,
            $data->identifier,
            $data->type,
            $data->physicalNumber,
            $data->label,
            $data->capabilities,
            $data->maximumVoltageMillivolts,
            $data->bootStrapping,
            $data->reserved,
            $data->notes,
        );

        if (!$data->active) {
            $pin->deactivate();
        }

        $this->repository->save($pin);
        $this->entityManager->flush();

        return $pin;
    }

    public function update(HardwarePin $pin, HardwarePinAdminData $data): HardwarePin
    {
        $pin->updateDetails($data->label ?? '', $data->physicalNumber, $data->notes);
        $pin->updateCapabilities($data->capabilities);
        $pin->updateMaximumVoltage($data->maximumVoltageMillivolts);
        $pin->setReserved($data->reserved);
        $pin->setBootStrapping($data->bootStrapping);

        $data->active ? $pin->activate() : $pin->deactivate();

        $this->repository->save($pin);
        $this->entityManager->flush();

        return $pin;
    }
}
