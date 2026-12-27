<?php

declare(strict_types=1);

namespace App\Modules\Device\Domain\Entity;

use App\Modules\Device\Domain\Enum\DeviceStatus;
use App\Modules\Device\Domain\ValueObject\DeviceName;
use DateTimeImmutable;
use DomainException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'devices')]
#[ORM\Index(name: 'idx_device_project', columns: ['project_id'])]
#[ORM\Index(name: 'idx_device_status', columns: ['status'])]
final class Device
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'project_id', type: 'guid')]
    private string $projectId;

    #[ORM\Column(name: 'name', type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(name: 'status', type: 'string', length: 20, enumType: DeviceStatus::class)]
    private DeviceStatus $status;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    private function __construct(string $projectId, DeviceName $name,) {

        if (!Uuid::isValid($projectId)) {
            throw new DomainException('Invalid project identifier.');
        }

        $now = new DateTimeImmutable();

        $this->id = Uuid::v7()->toRfc4122();
        $this->projectId = strtolower($projectId);
        $this->name = $name->getValue();
        $this->status = DeviceStatus::DRAFT;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Creates a new logical device belonging to a project.
     *
     * @throws DomainException When the project identifier is invalid.
     */
    public static function create(string $projectId, DeviceName $name,): self {
        return new self($projectId, $name);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getProjectId(): string
    {
        return $this->projectId;
    }

    public function getName(): DeviceName
    {
        return new DeviceName($this->name);
    }

    public function getStatus(): DeviceStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Renames the device.
     *
     * @throws DomainException When the device is archived.
     */
    public function rename(DeviceName $name): void
    {
        $this->assertEditable();

        if ($this->name === $name->getValue()) {
            return;
        }

        $this->name = $name->getValue();
        $this->touch();
    }

    /**
     * Activates the device.
     *
     * @throws DomainException When the current status prevents activation.
     */
    public function activate(): void
    {
        if (!$this->status->canActivate()) {
            throw new DomainException(sprintf('Device cannot be activated from status "%s".', $this->status->value));
        }

        $this->status = DeviceStatus::ACTIVE;
        $this->touch();
    }

    /**
     * Deactivates an active device.
     *
     * @throws DomainException When the device is not active.
     */
    public function deactivate(): void
    {
        if (!$this->status->canDeactivate()) {
            throw new DomainException(sprintf('Device cannot be deactivated from status "%s".', $this->status->value));
        }

        $this->status = DeviceStatus::INACTIVE;
        $this->touch();
    }

    /**
     * Archives the device.
     *
     * @throws DomainException When the device is already archived.
     */
    public function archive(): void
    {
        if (!$this->status->canArchive()) {
            throw new DomainException('Device is already archived.');
        }

        $this->status = DeviceStatus::ARCHIVED;
        $this->touch();
    }

    /**
     * Ensures that the device is not archived.
     *
     * @throws DomainException When the device is archived.
     */
    private function assertEditable(): void
    {
        if (!$this->status->isEditable()) {
            throw new DomainException('Archived devices cannot be modified.');
        }
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
