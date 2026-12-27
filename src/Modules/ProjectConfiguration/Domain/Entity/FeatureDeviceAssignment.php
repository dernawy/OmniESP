<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Entity;

use App\Modules\ProjectConfiguration\Domain\Enum\FeatureAssignmentRole;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Represents the assignment of a configured feature to a logical device.
 *
 * The Device module owns device records and their lifecycle.
 * This entity stores only the external device UUID and assignment metadata.
 *
 * Device membership in the owning project must be verified through
 * the Device module contract by the application service.
 */
#[ORM\Entity]
#[ORM\Table(name: 'feature_device_assignment')]
#[ORM\Index(name: 'idx_feature_device_assignment_device', columns: ['device_id'])]
#[ORM\Index(name: 'idx_feature_device_assignment_active', columns: ['is_active'])]
#[ORM\UniqueConstraint(name: 'uniq_feature_device_assignment_configuration_device', columns: ['configuration_id', 'device_id'])]
class FeatureDeviceAssignment
{
    /**
     * Unique assignment identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    /**
     * Owning feature configuration.
     */
    #[ORM\ManyToOne(targetEntity: ProjectFeatureConfiguration::class, inversedBy: 'deviceAssignments')]
    #[ORM\JoinColumn(name: 'configuration_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ProjectFeatureConfiguration $configuration;

    /**
     * UUID of the logical device owned by the Device module.
     */
    #[ORM\Column(name: 'device_id', type: 'guid')]
    private string $deviceId;

    /**
     * Functional role of the assigned device.
     */
    #[ORM\Column(type: 'string', length: 20, enumType: FeatureAssignmentRole::class)]
    private FeatureAssignmentRole $role;

    /**
     * Indicates whether the assignment is currently active.
     */
    #[ORM\Column(name: 'is_active', type: 'boolean')]
    private bool $active;

    /**
     * Creation timestamp.
     */
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /**
     * Last modification timestamp.
     */
    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /**
     * Creates a feature-to-device assignment.
     *
     * @param ProjectFeatureConfiguration $configuration Owning aggregate.
     * @param string $deviceId Logical device UUID.
     * @param FeatureAssignmentRole $role Functional assignment role.
     * @param bool $active Initial assignment state.
     *
     * @throws \InvalidArgumentException When the device UUID is invalid.
     */
    public function __construct(ProjectFeatureConfiguration $configuration, string $deviceId, FeatureAssignmentRole $role = FeatureAssignmentRole::PRIMARY, bool $active = true) {

        $this->id = Uuid::v4()->toRfc4122();
        $this->configuration = $configuration;
        $this->deviceId = self::normalizeUuid($deviceId);
        $this->role = $role;
        $this->active = $active;

        $now = new \DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Returns the assignment UUID.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the owning feature configuration.
     */
    public function getConfiguration(): ProjectFeatureConfiguration
    {
        return $this->configuration;
    }

    /**
     * Returns the assigned device UUID.
     */
    public function getDeviceId(): string
    {
        return $this->deviceId;
    }

    /**
     * Returns the assignment role.
     */
    public function getRole(): FeatureAssignmentRole
    {
        return $this->role;
    }

    /**
     * Determines whether the assignment is active.
     */
    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * Returns the creation timestamp.
     */
    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Returns the last modification timestamp.
     */
    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Changes the assignment role.
     *
     * @throws \DomainException When the owning configuration is not editable.
     */
    public function changeRole(FeatureAssignmentRole $role): void
    {
        $this->configuration->assertEditable();

        if ($this->role === $role) {
            return;
        }

        $this->role = $role;
        $this->touch();
        $this->configuration->recordChildChange();
    }

    /**
     * Activates the assignment.
     *
     * This does not activate or modify the device itself.
     *
     * @throws \DomainException When the owning configuration is not editable.
     */
    public function activate(): void
    {
        $this->configuration->assertEditable();

        if ($this->active) {
            return;
        }

        $this->active = true;
        $this->touch();
        $this->configuration->recordChildChange();
    }

    /**
     * Deactivates the assignment.
     *
     * This does not deactivate or modify the device itself.
     *
     * @throws \DomainException When the owning configuration is not editable.
     */
    public function deactivate(): void
    {
        $this->configuration->assertEditable();

        if (!$this->active) {
            return;
        }

        $this->active = false;
        $this->touch();
        $this->configuration->recordChildChange();
    }

    /**
     * Normalizes and validates a UUID.
     *
     * @throws \InvalidArgumentException When the UUID is invalid.
     */
    private static function normalizeUuid(string $value): string
    {
        $value = trim($value);

        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException('The device identifier must be a valid UUID.');
        }

        return Uuid::fromString($value)->toRfc4122();
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
