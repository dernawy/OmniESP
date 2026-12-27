<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Entity;

use App\Modules\ProjectConfiguration\Domain\Enum\ConfigurationTemplateStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use DomainException;
use InvalidArgumentException;

/**
 * Aggregate root representing a reusable project configuration template.
 *
 * A template stores FeatureCatalog references and reusable parameter values.
 * It does not own feature definitions, projects, devices or hardware.
 */
#[ORM\Entity]
#[ORM\Table(name: 'configuration_template')]
#[ORM\UniqueConstraint(name: 'uniq_configuration_template_code', columns: ['code'])]
#[ORM\Index(name: 'idx_configuration_template_status', columns: ['status'])]
class ConfigurationTemplate
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(type: 'string', length: 80)]
    private string $code;

    #[ORM\Column(type: 'string', length: 150)]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(type: 'string', length: 20, enumType: ConfigurationTemplateStatus::class,)]
    private ConfigurationTemplateStatus $status;

    #[ORM\Column(type: 'integer')]
    private int $version = 1;

    /**
     * @var Collection<int, ConfigurationTemplateFeature>
     */
    #[ORM\OneToMany(targetEntity: ConfigurationTemplateFeature::class, mappedBy: 'template', cascade: ['persist'], orphanRemoval: true,)]
    #[ORM\OrderBy(['position' => 'ASC', 'createdAt' => 'ASC'])]
    private Collection $features;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $code, string $name, ?string $description = null,) {
        $this->id = Uuid::v7()->toRfc4122();
        $this->code = $this->normalizeCode($code);
        $this->name = $this->normalizeName($name);
        $this->description = $this->normalizeDescription($description);
        $this->status = ConfigurationTemplateStatus::DRAFT;
        $this->features = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getStatus(): ConfigurationTemplateStatus
    {
        return $this->status;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    /**
     * @return list<ConfigurationTemplateFeature>
     */
    public function getFeatures(): array
    {
        return array_values($this->features->toArray());
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function rename(string $name): void
    {
        $this->assertEditable();
        $this->name = $this->normalizeName($name);
        $this->touch();
    }

    public function changeDescription(?string $description): void
    {
        $this->assertEditable();
        $this->description = $this->normalizeDescription($description);
        $this->touch();
    }

    /**
     * Adds a feature entry to the template.
     *
     * @param array<string, mixed> $parameterValues
     */
    public function addFeature(string $featureDefinitionId, array $parameterValues = [], int $position = 0,): ConfigurationTemplateFeature {

        $this->assertEditable();

        foreach ($this->features as $existingFeature) {
            if ($existingFeature->getFeatureDefinitionId() === Uuid::fromString($featureDefinitionId)->toRfc4122()) {
                throw new DomainException('The feature is already included in this template.',);
            }
        }

        $feature = new ConfigurationTemplateFeature($this, $featureDefinitionId, $parameterValues, $position,);

        $this->features->add($feature);
        $this->touch();

        return $feature;
    }

    /**
     * Removes a feature entry from the template.
     */
    public function removeFeature(string $featureEntryId): void
    {
        $this->assertEditable();

        foreach ($this->features as $feature) {
            if ($feature->getId() === $featureEntryId) {
                $this->features->removeElement($feature);
                $this->touch();

                return;
            }
        }

        throw new DomainException('The template feature entry was not found.');
    }

    /**
     * Activates the template after its contents have been prepared.
     *
     * Detailed FeatureCatalog validation is performed by the application service
     * before this method is called.
     */
    public function activate(): void
    {
        if ($this->status !== ConfigurationTemplateStatus::DRAFT) {
            throw new DomainException('Only draft templates can be activated.');
        }

        if ($this->features->isEmpty()) {
            throw new DomainException('A template must contain at least one feature.');
        }

        $this->status = ConfigurationTemplateStatus::ACTIVE;
        $this->touch();
    }

    /**
     * Archives an active template so it can no longer be applied.
     */
    public function archive(): void
    {
        if ($this->status !== ConfigurationTemplateStatus::ACTIVE) {
            throw new DomainException('Only active templates can be archived.');
        }

        $this->status = ConfigurationTemplateStatus::ARCHIVED;
        $this->touch();
    }

    /**
     * Creates a new editable draft based on this template.
     *
     * The original template remains unchanged.
     */
    public function createNextDraftVersion(): self
    {
        if ($this->status !== ConfigurationTemplateStatus::ACTIVE) {
            throw new DomainException('Only active templates can be used as the basis for a new version.',);
        }

        $draft = new self($this->code . '-v' . ($this->version + 1), $this->name, $this->description,);

        $draft->version = $this->version + 1;

        foreach ($this->features as $feature) {
            $draft->addFeature($feature->getFeatureDefinitionId(), $feature->getParameterValues(), $feature->getPosition(),);
        }

        return $draft;
    }

    private function assertEditable(): void
    {
        if (!$this->status->isEditable()) {
            throw new DomainException('Only draft templates can be modified.');
        }
    }

    private function normalizeCode(string $code): string
    {
        $code = strtolower(trim($code));

        if ($code === '' || !preg_match('/^[a-z0-9][a-z0-9._-]{1,79}$/', $code)) {
            throw new InvalidArgumentException('Template code must contain 2–80 lowercase letters, numbers, dots, underscores or hyphens.',);
        }

        return $code;
    }

    private function normalizeName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 150) {
            throw new InvalidArgumentException('Template name must contain between 1 and 150 characters.',);
        }

        return $name;
    }

    private function normalizeDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $description = trim($description);

        return $description === '' ? null : $description;
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
