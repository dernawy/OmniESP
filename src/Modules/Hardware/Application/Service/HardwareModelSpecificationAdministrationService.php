<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\Service;

use App\Modules\Hardware\Application\DTO\HardwareModelSpecificationAdminData;
use App\Modules\Hardware\Domain\Entity\HardwareModelSpecification;
use App\Modules\Hardware\Domain\Repository\HardwareModelSpecificationRepositoryInterface;
use App\Modules\Hardware\Domain\ValueObject\VoltageRange;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;

final readonly class HardwareModelSpecificationAdministrationService
{
    public function __construct(private HardwareModelSpecificationRepositoryInterface $repository, private EntityManagerInterface $entityManager,) {
    }

    public function save(HardwareModelSpecificationAdminData $data): HardwareModelSpecification
    {
        if ($data->hardwareModel === null) {
            throw new InvalidArgumentException('A hardware model is required.');
        }

        $specification = $this->repository->findByHardwareModel($data->hardwareModel);

        if ($specification === null) {
            $specification = new HardwareModelSpecification($data->hardwareModel);
        }

        $specification->setArchitecture($data->architecture !== '' ? $data->architecture : null);
        $specification->setProcessor($data->processor !== '' ? $data->processor : null);
        $specification->setCpuFrequencyHz($data->cpuFrequencyHz);
        $specification->setFlashMemoryKb($data->flashMemoryKb);
        $specification->setRamKb($data->ramKb);
        $specification->setRomKb($data->romKb);
        $specification->setConnectivity($data->connectivity);
        $specification->setGpioCount($data->gpioCount);
        $specification->setAdcChannels($data->adcChannels);
        $specification->setDacChannels($data->dacChannels);
        $specification->setPwmChannels($data->pwmChannels);
        $specification->setSupportedFeatures($data->supportedFeatures);
        $specification->setNotes($data->notes);

        $specification->setOperatingVoltageRange($this->createVoltageRange($data->minimumOperatingVoltageMillivolts, $data->maximumOperatingVoltageMillivolts));

        $specification->setLogicVoltageRange($this->createVoltageRange($data->minimumLogicVoltageMillivolts, $data->maximumLogicVoltageMillivolts));

        $this->repository->save($specification);
        $this->entityManager->flush();

        return $specification;
    }

    private function createVoltageRange(?int $minimum, ?int $maximum): ?VoltageRange
    {
        if ($minimum === null && $maximum === null) {
            return null;
        }

        if ($minimum === null || $maximum === null) {
            throw new InvalidArgumentException('Both minimum and maximum voltage values must be provided.');
        }

        return new VoltageRange($minimum, $maximum);
    }
}
