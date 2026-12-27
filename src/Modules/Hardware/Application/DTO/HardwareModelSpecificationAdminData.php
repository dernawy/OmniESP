<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\DTO;

use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwareModelSpecification;
use App\Modules\Hardware\Domain\Enum\HardwareConnectivity;

/**
 * Transfers technical specification data between forms and application
 * services.
 *
 * Voltage and temperature limits are represented as separate minimum
 * and maximum values so the application service can reconstruct and
 * validate the corresponding domain objects and ranges.
 */
final class HardwareModelSpecificationAdminData
{
    public ?HardwareModel $hardwareModel = null;

    public string $architecture = '';

    public string $processor = '';

    public ?int $cpuFrequencyHz = null;

    public ?int $flashMemoryKb = null;

    public ?int $ramKb = null;

    public ?int $romKb = null;

    /**
     * @var list<HardwareConnectivity>
     */
    public array $connectivity = [];

    public ?int $gpioCount = null;

    public ?int $adcChannels = null;

    public ?int $dacChannels = null;

    public ?int $pwmChannels = null;

    public ?int $minimumOperatingTemperatureCelsius = null;

    public ?int $maximumOperatingTemperatureCelsius = null;

    public ?int $minimumOperatingVoltageMillivolts = null;

    public ?int $maximumOperatingVoltageMillivolts = null;

    public ?int $minimumLogicVoltageMillivolts = null;

    public ?int $maximumLogicVoltageMillivolts = null;

    /**
     * @var list<string>
     */
    public array $supportedFeatures = [];

    public ?string $notes = null;

    /**
     * Builds the administration DTO from an existing specification.
     *
     * Legacy and current duplicate memory/channel fields are handled
     * together. Current fields take precedence when both are populated.
     */
    public static function fromEntity(
        HardwareModelSpecification $specification,
    ): self {
        $data = new self();

        $data->hardwareModel = $specification->getHardwareModel();

        $data->architecture = $specification->getArchitecture() ?? '';
        $data->processor = $specification->getProcessor() ?? '';

        $data->cpuFrequencyHz = $specification->getCpuFrequencyHz();
        $data->flashMemoryKb = $specification->getFlashMemoryKb();

        $data->ramKb = $specification->getRamKb()
            ?? $specification->getRamMemoryKb();

        $data->romKb = $specification->getRomKb()
            ?? $specification->getRomMemoryKb();

        $data->connectivity = $specification->getConnectivity();

        $data->gpioCount = $specification->getGpioCount();

        $data->adcChannels = $specification->getAdcChannels()
            ?? $specification->getAdcChannelCount();

        $data->dacChannels = $specification->getDacChannels()
            ?? $specification->getDacChannelCount();

        $data->pwmChannels = $specification->getPwmChannels()
            ?? $specification->getPwmChannelCount();

        $data->minimumOperatingTemperatureCelsius =
            $specification->getMinimumOperatingTemperatureCelsius();

        $data->maximumOperatingTemperatureCelsius =
            $specification->getMaximumOperatingTemperatureCelsius();

        $operatingVoltage = $specification->getOperatingVoltageRange();

        if ($operatingVoltage !== null) {
            $data->minimumOperatingVoltageMillivolts =
                $operatingVoltage->getMinimumMillivolts();

            $data->maximumOperatingVoltageMillivolts =
                $operatingVoltage->getMaximumMillivolts();
        }

        $logicVoltage = $specification->getLogicVoltageRange();

        if ($logicVoltage !== null) {
            $data->minimumLogicVoltageMillivolts =
                $logicVoltage->getMinimumMillivolts();

            $data->maximumLogicVoltageMillivolts =
                $logicVoltage->getMaximumMillivolts();
        }

        $data->supportedFeatures = $specification->getSupportedFeatures();
        $data->notes = $specification->getNotes();

        return $data;
    }
}
