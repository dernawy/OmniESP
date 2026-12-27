<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'hardware_interface_pin_assignment', indexes: [new ORM\Index(name: 'idx_hw_assignment_interface', columns: ['interface_id']), new ORM\Index(name: 'idx_hw_assignment_pin', columns: ['pin_id']),], uniqueConstraints: [new ORM\UniqueConstraint(name: 'uniq_hw_interface_pin_signal', columns: ['interface_id', 'pin_id', 'signal_name']),])]
class HardwareInterfacePinAssignment
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: HardwareInterface::class)]
    #[ORM\JoinColumn(name: 'interface_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private HardwareInterface $hardwareInterface;

    #[ORM\ManyToOne(targetEntity: HardwarePin::class)]
    #[ORM\JoinColumn(name: 'pin_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private HardwarePin $hardwarePin;

    #[ORM\Column(name: 'signal_name', length: 32)]
    private string $signalName;

    #[ORM\Column(name: 'is_required')]
    private bool $required;

    #[ORM\Column(name: 'is_default')]
    private bool $default;

    #[ORM\Column(name: 'created_at')]
    private DateTimeImmutable $createdAt;

    /**
     * Associates a hardware pin with a signal of a hardware interface.
     *
     * Both the interface and the pin must belong to the same hardware model.
     */
    public function __construct(HardwareInterface $hardwareInterface, HardwarePin $hardwarePin, string $signalName, bool $required = true, bool $default = false,) {

        if ($hardwareInterface->getHardwareModel() !== $hardwarePin->getHardwareModel()) {
            throw new InvalidArgumentException('The interface and pin must belong to the same hardware model.');
        }

        if (!$hardwarePin->getType()->canCarrySignal()) {
            throw new InvalidArgumentException('Power, ground and disconnected pins cannot be assigned as interface signals.');
        }

        $this->id = Uuid::v4()->toRfc4122();
        $this->hardwareInterface = $hardwareInterface;
        $this->hardwarePin = $hardwarePin;
        $this->signalName = self::normalizeSignalName($signalName);
        $this->required = $required;
        $this->default = $default;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getHardwareInterface(): HardwareInterface
    {
        return $this->hardwareInterface;
    }

    public function getHardwarePin(): HardwarePin
    {
        return $this->hardwarePin;
    }

    public function getSignalName(): string
    {
        return $this->signalName;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function isDefault(): bool
    {
        return $this->default;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Updates the assignment's signal name and selection flags.
     */
    public function update(string $signalName, bool $required, bool $default,): void {

        $this->signalName = self::normalizeSignalName($signalName);
        $this->required = $required;
        $this->default = $default;
    }

    /**
     * Validates and normalizes a signal identifier.
     *
     * Examples: SDA, SCL, MOSI, MISO, SCK, TX, RX, BCLK, WS.
     */
    private static function normalizeSignalName(string $signalName): string
    {
        $signalName = strtoupper(trim($signalName));

        if ($signalName === '' || strlen($signalName) > 32 || !preg_match('/^[A-Z][A-Z0-9_]*$/', $signalName)) {
            throw new InvalidArgumentException('The signal name must start with a letter and contain only letters, numbers and underscores.');
        }

        return $signalName;
    }
}
