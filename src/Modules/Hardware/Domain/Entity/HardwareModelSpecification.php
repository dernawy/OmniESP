<?php
declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use App\Modules\Hardware\Domain\Enum\HardwareConnectivity;
use App\Modules\Hardware\Domain\ValueObject\VoltageRange;
use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'hardware_model_specification')]
#[ORM\HasLifecycleCallbacks]
class HardwareModelSpecification
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    /**
     * The hardware model owning this specification.
     *
     * This is the owning side of the one-to-one Doctrine relationship.
     */
    #[ORM\OneToOne(targetEntity: HardwareModel::class, inversedBy: 'specification')]
    #[ORM\JoinColumn(name: 'hardware_model_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private HardwareModel $hardwareModel;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $architecture = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $processor = null;

    /**
     * Processor frequency in Hz.
     */
    #[ORM\Column(type: 'bigint', nullable: true)]
    private ?string $cpuFrequencyHz = null;

    /**
     * Memory capacities are expressed in kilobytes.
     */
    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $flashMemoryKb = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $ramMemoryKb = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $romMemoryKb = null;

    /**
     * Backed enum values are persisted as a JSON array.
     *
     * Example: ["wifi", "bluetooth", "uart", "i2c", "spi"].
     *
     * A hardware model can support multiple connectivity technologies.
     *
     * @var list<string>
     */
    #[ORM\Column(type: 'json')]
    private array $connectivity = [];

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $gpioCount = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $adcChannelCount = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $dacChannelCount = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $pwmChannelCount = null;

    /**
     * RAM capacity in kilobytes.
     */
    #[ORM\Column(name: 'ram_kb', type: 'integer', nullable: true)]
    private ?int $ramKb = null;

    /**
     * ROM capacity in kilobytes.
     */
    #[ORM\Column(name: 'rom_kb', type: 'integer', nullable: true)]
    private ?int $romKb = null;

    /**
     * Number of available ADC channels.
     */
    #[ORM\Column(name: 'adc_channels', type: 'integer', nullable: true)]
    private ?int $adcChannels = null;

    /**
     * Number of available DAC channels.
     */
    #[ORM\Column(name: 'dac_channels', type: 'integer', nullable: true)]
    private ?int $dacChannels = null;

    /**
     * Number of available PWM channels.
     */
    #[ORM\Column(name: 'pwm_channels', type: 'integer', nullable: true)]
    private ?int $pwmChannels = null;

    /**
     * Operating temperature limits in degrees Celsius.
     */
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $minimumOperatingTemperatureCelsius = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $maximumOperatingTemperatureCelsius = null;

    /**
     * VoltageRange objects are reconstructed from these scalar columns.
     * All voltage values are expressed in millivolts.
     */
    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $operatingVoltageMinimumMillivolts = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $operatingVoltageMaximumMillivolts = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $logicVoltageMinimumMillivolts = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $logicVoltageMaximumMillivolts = null;

    /**
     * Additional documented hardware capabilities.
     *
     * @var list<string>
     */
    #[ORM\Column(type: 'json')]
    private array $supportedFeatures = [];

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    #[ORM\Column]
    private DateTimeImmutable $updatedAt;

    /**
     * Creates a specification for a hardware model.
     *
     * Each hardware model can have only one specification.
     */
    public function __construct(HardwareModel $hardwareModel)
    {
        if ($hardwareModel->getSpecification() !== null) {
            throw new LogicException('This hardware model already has a specification.');
        }

        $this->id = Uuid::v7()->toRfc4122();
        $this->hardwareModel = $hardwareModel;

        // Keep the inverse side of the relationship synchronized.
        $hardwareModel->setSpecification($this);

        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getHardwareModel(): HardwareModel
    {
        return $this->hardwareModel;
    }

    public function getArchitecture(): ?string
    {
        return $this->architecture;
    }

    public function setArchitecture(?string $architecture): self
    {
        $this->architecture = self::normalizeOptionalText($architecture, 150);

        return $this;
    }

    public function getProcessor(): ?string
    {
        return $this->processor;
    }

    public function setProcessor(?string $processor): self
    {
        $this->processor = self::normalizeOptionalText($processor, 150);

        return $this;
    }

    /**
     * Returns processor frequency in Hz.
     */
    public function getCpuFrequencyHz(): ?int
    {
        return $this->cpuFrequencyHz === null ? null : (int) $this->cpuFrequencyHz;
    }

    /**
     * Sets processor frequency in Hz.
     */
    public function setCpuFrequencyHz(?int $frequencyHz): self
    {
        if ($frequencyHz !== null && $frequencyHz < 0) {
            throw new InvalidArgumentException('CPU frequency cannot be negative.');
        }

        $this->cpuFrequencyHz = $frequencyHz === null ? null : (string) $frequencyHz;

        return $this;
    }

    public function getFlashMemoryKb(): ?int
    {
        return $this->flashMemoryKb;
    }

    public function setFlashMemoryKb(?int $capacity): self
    {
        $this->flashMemoryKb = self::validateNonNegative($capacity, 'Flash memory capacity');

        return $this;
    }

    public function getRamMemoryKb(): ?int
    {
        return $this->ramMemoryKb;
    }

    public function setRamMemoryKb(?int $capacity): self
    {
        $this->ramMemoryKb = self::validateNonNegative($capacity, 'RAM capacity');

        return $this;
    }

    public function getRomMemoryKb(): ?int
    {
        return $this->romMemoryKb;
    }

    public function setRomMemoryKb(?int $capacity): self
    {
        $this->romMemoryKb = self::validateNonNegative($capacity, 'ROM capacity');

        return $this;
    }

    /**
     * Returns the supported connectivity technologies.
     *
     * @return list<HardwareConnectivity>
     */
    public function getConnectivity(): array
    {
        return array_map(static fn (string $value): HardwareConnectivity => HardwareConnectivity::from($value), $this->connectivity);
    }

    /**
     * Replaces the connectivity capabilities of this model.
     *
     * @param list<HardwareConnectivity> $connectivity
     */
    public function setConnectivity(array $connectivity): self
    {
        $values = [];

        foreach ($connectivity as $technology) {
            if (!$technology instanceof HardwareConnectivity) {
                throw new InvalidArgumentException('Every connectivity entry must be a HardwareConnectivity enum.');
            }

            $values[] = $technology->value;
        }

        $this->connectivity = array_values(array_unique($values));

        return $this;
    }

    public function supportsConnectivity(HardwareConnectivity $technology): bool {
        return in_array($technology->value, $this->connectivity, true);
    }

    public function getGpioCount(): ?int
    {
        return $this->gpioCount;
    }

    public function setGpioCount(?int $count): self
    {
        $this->gpioCount = self::validateNonNegative($count, 'GPIO count');

        return $this;
    }

    public function getAdcChannelCount(): ?int
    {
        return $this->adcChannelCount;
    }

    public function setAdcChannelCount(?int $count): self
    {
        $this->adcChannelCount = self::validateNonNegative($count, 'ADC channel count');

        return $this;
    }

    public function getDacChannelCount(): ?int
    {
        return $this->dacChannelCount;
    }

    public function setDacChannelCount(?int $count): self
    {
        $this->dacChannelCount = self::validateNonNegative($count, 'DAC channel count');

        return $this;
    }

    public function getPwmChannelCount(): ?int
    {
        return $this->pwmChannelCount;
    }

    public function setPwmChannelCount(?int $count): self
    {
        $this->pwmChannelCount = self::validateNonNegative($count, 'PWM channel count');

        return $this;
    }

    /**
     * Updates the RAM capacity, expressed in kilobytes.
     */
    public function setRamKb(?int $ramKb): void
    {
        $this->assertNonNegativeValue($ramKb, 'RAM');
        $this->ramKb = $ramKb;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Returns the RAM capacity in kilobytes.
     */
    public function getRamKb(): ?int
    {
        return $this->ramKb;
    }

    /**
     * Updates the ROM capacity, expressed in kilobytes.
     */
    public function setRomKb(?int $romKb): void
    {
        $this->assertNonNegativeValue($romKb, 'ROM');
        $this->romKb = $romKb;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Returns the ROM capacity in kilobytes.
     */
    public function getRomKb(): ?int
    {
        return $this->romKb;
    }

    /**
     * Returns the number of available PWM channels.
     */
    public function getPwmChannels(): ?int
    {
        return $this->pwmChannels;
    }

    /**
     * Updates the number of available PWM channels.
     *
     * @throws \InvalidArgumentException When the value is negative.
     */
    public function setPwmChannels(?int $pwmChannels): void
    {
        $this->assertNonNegativeValue($pwmChannels, 'PWM channels');

        $this->pwmChannels = $pwmChannels;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Updates the number of ADC channels.
     */
    public function setAdcChannels(?int $adcChannels): void
    {
        $this->assertNonNegativeValue($adcChannels, 'ADC channels');
        $this->adcChannels = $adcChannels;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Returns the number of available ADC channels.
     */
    public function getAdcChannels(): ?int
    {
        return $this->adcChannels;
    }

    /**
     * Updates the number of DAC channels.
     */
    public function setDacChannels(?int $dacChannels): void
    {
        $this->assertNonNegativeValue($dacChannels, 'DAC channels');
        $this->dacChannels = $dacChannels;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Returns the number of available DAC channels.
     */
    public function getDacChannels(): ?int
    {
        return $this->dacChannels;
    }

    /**
     * Ensures that optional hardware specification values cannot be negative.
     */
    private function assertNonNegativeValue(?int $value, string $field): void
    {
        if ($value !== null && $value < 0) {
            throw new \InvalidArgumentException(sprintf('%s cannot be negative.', $field));
        }
    }

    public function getMinimumOperatingTemperatureCelsius(): ?int
    {
        return $this->minimumOperatingTemperatureCelsius;
    }

    public function getMaximumOperatingTemperatureCelsius(): ?int
    {
        return $this->maximumOperatingTemperatureCelsius;
    }

    public function setOperatingTemperatureRange(?int $minimumCelsius, ?int $maximumCelsius): self {
        if (($minimumCelsius === null) !== ($maximumCelsius === null)) {
            throw new InvalidArgumentException('Both operating temperature limits must be provided together.');
        }

        if ($minimumCelsius !== null && $maximumCelsius !== null && $minimumCelsius > $maximumCelsius) {
            throw new InvalidArgumentException('Minimum operating temperature cannot exceed maximum temperature.');
        }

        $this->minimumOperatingTemperatureCelsius = $minimumCelsius;
        $this->maximumOperatingTemperatureCelsius = $maximumCelsius;

        return $this;
    }

    public function getOperatingVoltageRange(): ?VoltageRange
    {
        if ($this->operatingVoltageMinimumMillivolts === null || $this->operatingVoltageMaximumMillivolts === null) {
            return null;
        }

        return new VoltageRange($this->operatingVoltageMinimumMillivolts, $this->operatingVoltageMaximumMillivolts);
    }

    public function setOperatingVoltageRange(?VoltageRange $range): self {
        $this->operatingVoltageMinimumMillivolts = $range?->getMinimumMillivolts();

        $this->operatingVoltageMaximumMillivolts = $range?->getMaximumMillivolts();

        return $this;
    }

    public function getLogicVoltageRange(): ?VoltageRange
    {
        if ($this->logicVoltageMinimumMillivolts === null || $this->logicVoltageMaximumMillivolts === null) {
            return null;
        }

        return new VoltageRange($this->logicVoltageMinimumMillivolts, $this->logicVoltageMaximumMillivolts);
    }

    public function setLogicVoltageRange(?VoltageRange $range): self
    {
        $this->logicVoltageMinimumMillivolts = $range?->getMinimumMillivolts();

        $this->logicVoltageMaximumMillivolts = $range?->getMaximumMillivolts();

        return $this;
    }

    /**
     * Returns the additional supported hardware features.
     *
     * @return list<string>
     */
    public function getSupportedFeatures(): array
    {
        return $this->supportedFeatures;
    }

    /**
     * Replaces the supported feature list.
     *
     * @param list<string> $features
     */
    public function setSupportedFeatures(array $features): self
    {
        $normalized = [];

        foreach ($features as $feature) {
            if (!is_string($feature) || trim($feature) === '') {
                throw new InvalidArgumentException('Supported features must be non-empty strings.');
            }

            $normalized[] = trim($feature);
        }

        $this->supportedFeatures = array_values(array_unique($normalized));

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = $notes === null ? null : trim($notes);

        return $this;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    /**
     * Validates optional non-negative integer values.
     */
    private static function validateNonNegative(?int $value, string $field): ?int {
        if ($value !== null && $value < 0) {
            throw new InvalidArgumentException(sprintf('%s cannot be negative.', $field));
        }

        return $value;
    }

    /**
     * Normalizes optional text fields and enforces their maximum length.
     */
    private static function normalizeOptionalText(?string $value, int $maximumLength): ?string {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > $maximumLength) {
            throw new InvalidArgumentException(sprintf('Text cannot exceed %d characters.', $maximumLength));
        }

        return $value;
    }
}
