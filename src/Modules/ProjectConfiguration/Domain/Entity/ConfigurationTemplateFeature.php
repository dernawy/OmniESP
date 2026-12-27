<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use DomainException;
use InvalidArgumentException;

/**
 * Represents a feature entry inside a reusable configuration template.
 *
 * Feature and parameter identifiers are external references owned by
 * FeatureCatalog. This entity deliberately does not create Doctrine
 * associations to FeatureCatalog entities.
 */
#[ORM\Entity]
#[ORM\Table(name: 'configuration_template_feature')]
#[ORM\UniqueConstraint(name: 'uniq_template_feature', columns: ['template_id', 'feature_definition_id'],)]
#[ORM\Index(name: 'idx_template_feature_definition', columns: ['feature_definition_id'],)]
#[ORM\Index(name: 'idx_template_feature_position', columns: ['template_id', 'position'],)]
class ConfigurationTemplateFeature
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\ManyToOne(
        targetEntity: ConfigurationTemplate::class,
        inversedBy: 'features',
    )]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ConfigurationTemplate $template;

    #[ORM\Column(type: 'guid')]
    private string $featureDefinitionId;

    /**
     * @var array<string, mixed>
     */
    #[ORM\Column(type: 'json')]
    private array $parameterValues = [];

    #[ORM\Column(type: 'integer')]
    private int $position;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /**
     * Creates a feature entry for a configuration template.
     *
     * @param ConfigurationTemplate $template Parent template.
     * @param string $featureDefinitionId FeatureCatalog definition UUID.
     * @param array<string, mixed> $parameterValues Parameter codes mapped to values.
     * @param int $position Display and application order.
     */
    public function __construct(ConfigurationTemplate $template, string $featureDefinitionId, array $parameterValues = [], int $position = 0,) {
        $this->id = Uuid::v7()->toRfc4122();
        $this->template = $template;
        $this->featureDefinitionId = $this->normalizeUuid($featureDefinitionId);
        $this->parameterValues = $this->validateParameterValues($parameterValues);
        $this->position = $this->validatePosition($position);
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getTemplate(): ConfigurationTemplate
    {
        return $this->template;
    }

    public function getFeatureDefinitionId(): string
    {
        return $this->featureDefinitionId;
    }

    /**
     * @return array<string, mixed>
     */
    public function getParameterValues(): array
    {
        return $this->parameterValues;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Replaces the parameter values stored in this template entry.
     *
     * @param array<string, mixed> $parameterValues Parameter codes mapped to values.
     */
    public function replaceParameterValues(array $parameterValues): void
    {
        $this->assertTemplateEditable();
        $this->parameterValues = $this->validateParameterValues($parameterValues);
        $this->touch();
    }

    /**
     * Changes the feature's position in the template.
     */
    public function changePosition(int $position): void
    {
        $this->assertTemplateEditable();
        $this->position = $this->validatePosition($position);
        $this->touch();
    }

    /**
     * Ensures that the parent template is still editable.
     */
    private function assertTemplateEditable(): void
    {
        if (!$this->template->getStatus()->isEditable()) {
            throw new DomainException('Only draft configuration templates can be modified.',);
        }
    }

    /**
     * Validates parameter codes and JSON-compatible values.
     *
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function validateParameterValues(array $values): array
    {
        foreach ($values as $code => $value) {
            if (!is_string($code) || trim($code) === '') {
                throw new InvalidArgumentException('Template parameter codes must be non-empty strings.',);
            }

            try {
                json_encode($value, JSON_THROW_ON_ERROR);
            }
            catch (\JsonException $exception) {
                throw new InvalidArgumentException(sprintf('Parameter "%s" contains a non-JSON-compatible value.', $code), previous: $exception,);
            }
        }

        return $values;
    }

    /**
     * Validates and normalizes a UUID.
     */
    private function normalizeUuid(string $value): string
    {
        try {
            return Uuid::fromString($value)->toRfc4122();
        }
        catch (\InvalidArgumentException $exception) {
            throw new InvalidArgumentException('The feature definition identifier must be a valid UUID.', previous: $exception,);
        }
    }

    /**
     * Validates a non-negative position.
     */
    private function validatePosition(int $position): int
    {
        if ($position < 0) {
            throw new InvalidArgumentException('Template feature position cannot be negative.',);
        }

        return $position;
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
