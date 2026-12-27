<?php


declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service;

use App\Modules\Hardware\Application\DTO\HardwareManufacturerAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use App\Modules\Hardware\Domain\Repository\HardwareManufacturerRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

/**
 * Coordinates manufacturer creation and updates.
 *
 * The service preserves immutable manufacturer identity and delegates
 * all changes to the domain entity's methods.
 */
final readonly class HardwareManufacturerAdministrationService
{
    public function __construct(private HardwareManufacturerRepositoryInterface $manufacturerRepository, private EntityManagerInterface $entityManager,) {
    }

    /**
     * Creates a manufacturer after checking its unique code.
     */
    public function create(HardwareManufacturerAdminData $data): HardwareManufacturer {

        $code = strtolower(trim($data->code));

        if ($this->manufacturerRepository->findByCode($code) !== null) {
            throw new DomainException(sprintf('Manufacturer code "%s" already exists.', $code));
        }

        $manufacturer = new HardwareManufacturer(code: $code, name: $data->name, websiteUrl: $data->websiteUrl, description: $data->description,);

        if (!$data->isActive) {
            $manufacturer->deactivate();
        }

        $this->manufacturerRepository->save($manufacturer);
        $this->entityManager->flush();

        return $manufacturer;
    }

    /**
     * Updates mutable manufacturer properties.
     *
     * The manufacturer code is intentionally never modified.
     */
    public function update(string $manufacturerId, HardwareManufacturerAdminData $data,): HardwareManufacturer {

        $manufacturer = $this->manufacturerRepository->findById($manufacturerId);

        if ($manufacturer === null) {
            throw new DomainException('Manufacturer not found.');
        }

        $manufacturer->rename($data->name);
        $manufacturer->changeWebsiteUrl($data->websiteUrl);
        $manufacturer->updateDescription($data->description);

        if ($data->isActive) {
            $manufacturer->activate();
        }
        else
        {
            $manufacturer->deactivate();
        }

        $this->manufacturerRepository->save($manufacturer);
        $this->entityManager->flush();

        return $manufacturer;
    }
}
