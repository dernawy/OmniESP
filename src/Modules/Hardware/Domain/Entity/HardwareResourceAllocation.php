<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Domain\Entity;

use App\Modules\Hardware\Domain\Enum\HardwareResourceAllocationStatus;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'hardware_resource_allocation', indexes: [new ORM\Index(name: 'idx_hw_allocation_project_status', columns: ['project_reference', 'status']), new ORM\Index(name: 'idx_hw_allocation_resource_status', columns: ['resource_id', 'status']), new ORM\Index(name: 'idx_hw_allocation_project_consumer', columns: ['project_reference', 'consumer_reference']),])]
#[ORM\HasLifecycleCallbacks]
class HardwareResourceAllocation
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: HardwareResource::class)]
    #[ORM\JoinColumn(name: 'resource_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private HardwareResource $resource;

    /**
     * Stable identifier of the owning project.
     *
     * This deliberately is not a Doctrine association. The Project module
     * owns project persistence and lifecycle.
     */
    #[ORM\Column(name: 'project_reference', length: 64)]
    private string $projectReference;

    /**
     * Stable identifier of the component instance using this resource.
     *
     * This identifies a configured component, not the reusable component
     * catalogue entry.
     */
    #[ORM\Column(name: 'consumer_reference', length: 160)]
    private string $consumerReference;

    #[ORM\Column]
    private int $quantity;

    /**
     * Consumers may share a resource only when their compatibility keys
     * match and the resource's sharing policy allows it.
     *
     * Examples include consumers attached to the same I²C bus.
     */
    #[ORM\Column(name: 'sharing_key', length: 120, nullable: true)]
    private ?string $sharingKey;

    #[ORM\Column(enumType: HardwareResourceAllocationStatus::class)]
    private HardwareResourceAllocationStatus $status;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reason;

    #[ORM\Column(name: 'created_at')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at')]
    private DateTimeImmutable $updatedAt;

    public function __construct(HardwareResource $resource, string $projectReference, string $consumerReference, int $quantity = 1, ?string $sharingKey = null,) {

        if (!$resource->isActive()) {
            throw new InvalidArgumentException('An inactive resource cannot be allocated.');
        }

        if ($quantity < 1) {
            throw new InvalidArgumentException('The allocation quantity must be greater than zero.');
        }

        $this->id = Uuid::v4()->toRfc4122();
        $this->resource = $resource;
        $this->projectReference = self::normalizeReference($projectReference, 64, 'Project reference');
        $this->consumerReference = self::normalizeReference($consumerReference, 160, 'Consumer reference');
        $this->quantity = $quantity;
        $this->sharingKey = self::normalizeSharingKey($sharingKey);
        $this->status = HardwareResourceAllocationStatus::PROPOSED;
        $this->reason = null;

        $now = new DateTimeImmutable();
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getResource(): HardwareResource
    {
        return $this->resource;
    }

    public function getProjectReference(): string
    {
        return $this->projectReference;
    }

    public function getConsumerReference(): string
    {
        return $this->consumerReference;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getSharingKey(): ?string
    {
        return $this->sharingKey;
    }

    public function getStatus(): HardwareResourceAllocationStatus
    {
        return $this->status;
    }

    public function getReason(): ?string
    {
        return $this->reason;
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
     * Marks a proposed allocation as active.
     *
     * Conflict detection must be performed by the application workflow
     * before calling this method.
     */
    public function allocate(): void
    {
        if ($this->status !== HardwareResourceAllocationStatus::PROPOSED) {
            throw new InvalidArgumentException('Only a proposed allocation can be allocated.');
        }

        if (!$this->resource->isActive()) {
            throw new InvalidArgumentException('The resource is no longer active.');
        }

        $this->status = HardwareResourceAllocationStatus::ALLOCATED;
        $this->reason = null;
        $this->touch();
    }

    /**
     * Releases a previously allocated resource.
     */
    public function release(?string $reason = null): void
    {
        if ($this->status !== HardwareResourceAllocationStatus::ALLOCATED) {
            throw new InvalidArgumentException('Only an allocated resource can be released.');
        }

        $this->status = HardwareResourceAllocationStatus::RELEASED;
        $this->reason = self::normalizeReason($reason);
        $this->touch();
    }

    /**
     * Rejects a proposed allocation after a validation or conflict failure.
     */
    public function reject(string $reason): void
    {
        if ($this->status !== HardwareResourceAllocationStatus::PROPOSED) {
            throw new InvalidArgumentException('Only a proposed allocation can be rejected.');
        }

        $reason = self::normalizeReason($reason);

        if ($reason === null) {
            throw new InvalidArgumentException('A rejection reason is required.');
        }

        $this->status = HardwareResourceAllocationStatus::REJECTED;
        $this->reason = $reason;
        $this->touch();
    }

    #[ORM\PreUpdate]
    public function updateTimestamp(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }

    private static function normalizeReference(string $reference, int $maximumLength, string $fieldName,): string {

        $reference = trim($reference);

        if ($reference === '' || mb_strlen($reference) > $maximumLength) {
            throw new InvalidArgumentException(sprintf('%s must contain between 1 and %d characters.', $fieldName, $maximumLength));
        }

        return $reference;
    }

    private static function normalizeSharingKey(?string $sharingKey): ?string
    {
        if ($sharingKey === null) {
            return null;
        }

        $sharingKey = trim($sharingKey);

        if ($sharingKey === '') {
            return null;
        }

        if (mb_strlen($sharingKey) > 120) {
            throw new InvalidArgumentException('The sharing key cannot exceed 120 characters.');
        }

        return $sharingKey;
    }

    private static function normalizeReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }

        $reason = trim($reason);

        if ($reason === '') {
            return null;
        }

        if (mb_strlen($reason) > 10000) {
            throw new InvalidArgumentException('The allocation reason cannot exceed 10000 characters.');
        }

        return $reason;
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
