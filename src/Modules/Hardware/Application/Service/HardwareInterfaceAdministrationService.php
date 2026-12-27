<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service;

use App\Modules\Hardware\Application\DTO\HardwareInterfaceAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Repository\HardwareInterfaceRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

final readonly class HardwareInterfaceAdministrationService
{
    public function __construct(private HardwareInterfaceRepositoryInterface $repository, private EntityManagerInterface $entityManager,) {
    }

    public function create(HardwareInterfaceAdminData $data): HardwareInterface
    {
        if ($data->hardwareModel === null) {
            throw new InvalidArgumentException('A hardware model is required.');
        }

        $interface = new HardwareInterface(
            $data->hardwareModel,
            $data->code,
            $data->type,
            $data->name,
            $data->description,
            $data->maximumFrequencyHz,
            $data->hardwarePeripheral,
            $data->supportsMultipleDevices,
        );

        if (!$data->active) {
            $interface->deactivate();
        }

        $this->repository->save($interface);
        $this->entityManager->flush();

        return $interface;
    }

    public function update(HardwareInterface $interface, HardwareInterfaceAdminData $data): HardwareInterface {

        $interface->updateDetails($data->name, $data->description, $data->maximumFrequencyHz, $data->supportsMultipleDevices,);

        $data->active ? $interface->activate() : $interface->deactivate();

        $this->repository->save($interface);
        $this->entityManager->flush();

        return $interface;
    }
}
