<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service;

use App\Modules\Hardware\Application\DTO\HardwareFamilyAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Repository\HardwareFamilyRepositoryInterface;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

/**
 * Coordinates hardware family administration operations.
 *
 * This service keeps persistence and domain changes out of the
 * presentation layer. It also ensures that immutable family fields
 * are only supplied when a family is first created.
 */
final readonly class HardwareFamilyAdministrationService
{
    public function __construct(private HardwareFamilyRepositoryInterface $familyRepository, private EntityManagerInterface $entityManager,) {
    }

    /**
     * Creates a new hardware family.
     *
     * @throws DomainException When the family code already exists.
     */
    public function create(HardwareFamilyAdminData $data): HardwareFamily
    {
        $code = strtolower(trim($data->code));

        if ($this->familyRepository->findByCode($code) !== null) {
            throw new DomainException(sprintf('A hardware family with code "%s" already exists.', $code));
        }

        if ($data->platformType === null) {
            throw new DomainException('A hardware platform type is required.');
        }

        $family = new HardwareFamily(code: $code, name: $data->name, platformType: $data->platformType, description: $data->description, sortOrder: $data->sortOrder,);

        if (!$data->isActive) {
            $family->deactivate();
        }

        $this->familyRepository->save($family);
        $this->entityManager->flush();

        return $family;
    }

    /**
     * Updates mutable properties of an existing hardware family.
     *
     * The family code and platform type are deliberately not changed.
     *
     * @throws DomainException When the family no longer exists.
     */
    public function update(string $familyId, HardwareFamilyAdminData $data,): HardwareFamily {

        $family = $this->familyRepository->findById($familyId);

        if ($family === null) {
            throw new DomainException('The requested hardware family does not exist.');
        }

        $family->rename($data->name);
        $family->updateDescription($data->description);
        $family->setSortOrder($data->sortOrder);

        if ($data->isActive) {
            $family->activate();
        }
        else
        {
            $family->deactivate();
        }

        $this->familyRepository->save($family);
        $this->entityManager->flush();

        return $family;
    }
}
