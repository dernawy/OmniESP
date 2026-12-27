<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Entity;

use App\Modules\ProjectConfiguration\Domain\Enum\FeatureConfigurationStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Represents the project-specific configuration of a selected feature.
 *
 * This entity is the aggregate root for parameter values and device
 * assignments belonging to one selected FeatureCatalog definition.
 *
 * Project, Device, and FeatureCatalog records are referenced by UUID.
 * Their entities are deliberately not mapped as Doctrine associations.
 */
#[ORM\Entity]
#[ORM\Table(name: 'project_feature_configuration')]
#[ORM\Index(name: 'idx_project_feature_configuration_project', columns: ['project_id'])]
#[ORM\Index(name: 'idx_project_feature_configuration_feature', columns: ['feature_definition_id'])]
#[ORM\Index(name: 'idx_project_feature_configuration_status', columns: ['status'])]
#[ORM\UniqueConstraint(name: 'uniq_project_feature_configuration_project_feature', columns: ['project_id', 'feature_definition_id'])]
class ProjectFeatureConfiguration
{
    /**
     * Unique configuration identifier.
     */
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    /**
     * UUID of the owning Project module record.
     */
    #[ORM\Column(name: 'project_id', type: 'guid')]
    private string $projectId;

    /**
     * UUID of the FeatureCatalog definition.
     */
    #[ORM\Column(name: 'feature_definition_id', type: 'guid')]
    private string $featureDefinitionId;

    /**
     * Version of the FeatureCatalog configuration schema used when
     * this configuration was created or last migrated.
     */
    #[ORM\Column(name: 'configuration_schema_version', type: 'integer')]
    private int $configurationSchemaVersion;

    /**
     * Configuration validation and readiness status.
     */
    #[ORM\Column(type: 'string', length: 20, enumType: FeatureConfigurationStatus::class)]
    private FeatureConfigurationStatus $status;

    /**
     * Display and processing position within the project.
     */
    #[ORM\Column(type: 'integer')]
    private int $position;

    /**
     * Parameter values belonging to this feature configuration.
     *
     * Orphan removal ensures removed values are deleted when the
     * aggregate is persisted.
     *
     * @var ArrayCollection<int, FeatureParameterValue>
     */
    #[ORM\OneToMany(targetEntity: FeatureParameterValue::class, mappedBy: 'configuration', cascade: ['persist'], orphanRemoval: true)]
    private $parameterValues;

    /**
     * Device assignments belonging to this feature configuration.
     *
     * @var ArrayCollection<int, FeatureDeviceAssignment>
     */
    #[ORM\OneToMany(targetEntity: FeatureDeviceAssignment::class, mappedBy: 'configuration', cascade: ['persist'], orphanRemoval: true)]
    private $deviceAssignments;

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
     * Creates a project-specific feature configuration.
     *
     * @param string $projectId UUID of the owning project.
     * @param string $featureDefinitionId UUID of the FeatureCatalog definition.
     * @param int $configurationSchemaVersion Feature schema version.
     * @param int $position Display and processing position.
     *
     * @throws \InvalidArgumentException When an identifier or numeric
     *                                   value is invalid.
     */
    public function __construct(string $projectId, string $featureDefinitionId, int $configurationSchemaVersion = 1, int $position = 0) {

        $this->id = Uuid::v4()->toRfc4122();

        $this->projectId = self::normalizeUuid($projectId, 'projectId');
        $this->featureDefinitionId = self::normalizeUuid($featureDefinitionId, 'featureDefinitionId');

        $this->assertPositiveInteger($configurationSchemaVersion, 'configurationSchemaVersion');

        $this->assertNonNegativeInteger($position, 'position');

        $this->configurationSchemaVersion = $configurationSchemaVersion;
        $this->position = $position;
        $this->status = FeatureConfigurationStatus::DRAFT;

        $this->parameterValues = new ArrayCollection();
        $this->deviceAssignments = new ArrayCollection();

        $now = new \DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Returns the configuration UUID.
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Returns the owning project UUID.
     */
    public function getProjectId(): string
    {
        return $this->projectId;
    }

    /**
     * Returns the FeatureCatalog definition UUID.
     */
    public function getFeatureDefinitionId(): string
    {
        return $this->featureDefinitionId;
    }

    /**
     * Returns the configuration schema version.
     */
    public function getConfigurationSchemaVersion(): int
    {
        return $this->configurationSchemaVersion;
    }

    /**
     * Returns the configuration status.
     */
    public function getStatus(): FeatureConfigurationStatus
    {
        return $this->status;
    }

    /**
     * Determines whether this configuration can currently be edited.
     */
    public function isEditable(): bool
    {
        return $this->status->isEditable();
    }

    /**
     * Returns the display position.
     */
    public function getPosition(): int
    {
        return $this->position;
    }

    /**
     * Returns the parameter values as a read-only snapshot array.
     *
     * Returning an array prevents callers from bypassing aggregate
     * methods through direct collection manipulation.
     *
     * @return list<FeatureParameterValue>
     */
    public function getParameterValues(): array
    {
        return array_values($this->parameterValues->toArray());
    }

    /**
     * Returns the device assignments as a read-only snapshot array.
     *
     * @return list<FeatureDeviceAssignment>
     */
    public function getDeviceAssignments(): array
    {
        return array_values($this->deviceAssignments->toArray());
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
     * Verifies that the aggregate is currently editable.
     *
     * Child entities call this method before changing their values.
     *
     * @throws \DomainException When the configuration is not a draft.
     */
    public function assertEditable(): void
    {
        if (!$this->status->isEditable()) {
            throw new \DomainException('The feature configuration must be reopened before editing.');
        }
    }

    /**
     * Records a modification made by one of the aggregate's child entities.
     *
     * @throws \DomainException When the configuration is not editable.
     */
    public function recordChildChange(): void
    {
        $this->assertEditable();
        $this->touch();
    }

    /**
     * Changes the configuration schema version.
     *
     * @throws \InvalidArgumentException When the version is invalid.
     * @throws \DomainException When the configuration is not editable.
     */
    public function changeConfigurationSchemaVersion(int $version): void
    {
        $this->assertEditable();
        $this->assertPositiveInteger($version, 'version');

        if ($this->configurationSchemaVersion === $version) {
            return;
        }

        $this->configurationSchemaVersion = $version;
        $this->touch();
    }

    /**
     * Changes the display position.
     *
     * @throws \InvalidArgumentException When the position is negative.
     * @throws \DomainException When the configuration is not editable.
     */
    public function changePosition(int $position): void
    {
        $this->assertEditable();
        $this->assertNonNegativeInteger($position, 'position');

        if ($this->position === $position) {
            return;
        }

        $this->position = $position;
        $this->touch();
    }

    /**
     * Adds a parameter value to this aggregate.
     *
     * A parameter definition can only have one value in this
     * configuration.
     *
     * @throws \DomainException When the configuration is not editable,
     *                          the value belongs to another aggregate,
     *                          or the parameter is already present.
     */
    public function addParameterValue(FeatureParameterValue $value): void
    {
        $this->assertEditable();

        if ($value->getConfiguration() !== $this) {
            throw new \DomainException('The parameter value belongs to another configuration.');
        }

        foreach ($this->parameterValues as $existing) {

            if ($existing->getParameterDefinitionId() === $value->getParameterDefinitionId()) {
                throw new \DomainException('A value already exists for this parameter definition.');
            }
        }

        $this->parameterValues->add($value);
        $this->touch();
    }

    /**
     * Removes a parameter value from this aggregate.
     *
     * @throws \DomainException When the configuration is not editable
     *                          or the value does not belong to it.
     */
    public function removeParameterValue(FeatureParameterValue $value): void
    {
        $this->assertEditable();

        if (!$this->parameterValues->contains($value)) {
            throw new \DomainException('The parameter value does not belong to this configuration.');
        }

        $this->parameterValues->removeElement($value);
        $this->touch();
    }

    /**
     * Adds a device assignment to this aggregate.
     *
     * A device can only be assigned once to the same feature
     * configuration. Project membership is verified by the application
     * service through the Device module contract.
     *
     * @throws \DomainException When the configuration is not editable,
     *                          the assignment belongs elsewhere,
     *                          or the device is already assigned.
     */
    public function addDeviceAssignment(FeatureDeviceAssignment $assignment): void {

        $this->assertEditable();

        if ($assignment->getConfiguration() !== $this) {
            throw new \DomainException('The device assignment belongs to another configuration.');
        }

        foreach ($this->deviceAssignments as $existing) {
            if ($existing->getDeviceId() === $assignment->getDeviceId()) {
                throw new \DomainException('This device is already assigned to the feature.');
            }
        }

        $this->deviceAssignments->add($assignment);
        $this->touch();
    }

    /**
     * Removes a device assignment from this aggregate.
     *
     * @throws \DomainException When the configuration is not editable
     *                          or the assignment does not belong to it.
     */
    public function removeDeviceAssignment(FeatureDeviceAssignment $assignment): void {

        $this->assertEditable();

        if (!$this->deviceAssignments->contains($assignment)) {
            throw new \DomainException('The device assignment does not belong to this configuration.');
        }

        $this->deviceAssignments->removeElement($assignment);
        $this->touch();
    }

    /**
     * Marks the configuration as valid after successful validation.
     *
     * @throws \DomainException When the configuration is already ready.
     */
    public function markValid(): void
    {
        if ($this->status === FeatureConfigurationStatus::READY) {
            throw new \DomainException('A ready configuration must be reopened before validation.');
        }

        $this->status = FeatureConfigurationStatus::VALID;
        $this->touch();
    }

    /**
     * Marks the configuration as invalid after failed validation.
     *
     * @throws \DomainException When the configuration is already ready.
     */
    public function markInvalid(): void
    {
        if ($this->status === FeatureConfigurationStatus::READY) {
            throw new \DomainException('A ready configuration must be reopened before validation.');
        }

        $this->status = FeatureConfigurationStatus::INVALID;
        $this->touch();
    }

    /**
     * Marks a validated configuration as ready for downstream workflows.
     *
     * @throws \DomainException When the configuration has not passed
     *                          validation.
     */
    public function markReady(): void
    {
        if ($this->status !== FeatureConfigurationStatus::VALID) {
            throw new \DomainException('Only a valid configuration can be marked ready.');
        }

        $this->status = FeatureConfigurationStatus::READY;
        $this->touch();
    }

    /**
     * Reopens the configuration as a working draft.
     *
     * This does not modify the project or device lifecycle.
     */
    public function reopen(): void
    {
        if ($this->status === FeatureConfigurationStatus::DRAFT) {
            return;
        }

        $this->status = FeatureConfigurationStatus::DRAFT;
        $this->touch();
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Normalizes and validates a UUID identifier.
     *
     * @throws \InvalidArgumentException When the identifier is invalid.
     */
    private static function normalizeUuid(string $value, string $field): string
    {
        $value = trim($value);

        if (!Uuid::isValid($value)) {
            throw new \InvalidArgumentException(sprintf('The %s value must be a valid UUID.', $field));
        }

        return Uuid::fromString($value)->toRfc4122();
    }

    /**
     * Validates a strictly positive integer.
     *
     * @throws \InvalidArgumentException When the value is not positive.
     */
    private function assertPositiveInteger(int $value, string $field): void
    {
        if ($value < 1) {
            throw new \InvalidArgumentException(sprintf('%s must be greater than zero.', $field));
        }
    }

    /**
     * Validates a non-negative integer.
     *
     * @throws \InvalidArgumentException When the value is negative.
     */
    private function assertNonNegativeInteger(int $value, string $field): void
    {
        if ($value < 0) {
            throw new \InvalidArgumentException(sprintf('%s cannot be negative.', $field));
        }
    }
}
