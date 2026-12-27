<?php


declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureLifecycleStatus;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use InvalidArgumentException;
use JsonException;

/**
 * Coordinates administrative operations on feature definitions.
 *
 * The service checks repository-level uniqueness and delegates all
 * business invariants and lifecycle transitions to the domain entity.
 */
final readonly class FeatureDefinitionManagementService
{
    public function __construct(private FeatureDefinitionRepositoryInterface $featureRepository,) {
    }

    /**
     * Creates a new feature definition.
     *
     * New definitions always start in the DRAFT lifecycle state.
     *
     * @param array{
     *     code: string,
     *     name: string,
     *     category: FeatureCategory,
     *     description?: string|null,
     *     metadataJson?: string
     * } $data Validated form data.
     *
     * @return FeatureDefinition The persisted feature definition.
     *
     * @throws InvalidArgumentException When the code already exists.
     * @throws JsonException When metadata contains invalid JSON.
     */
    public function create(array $data): FeatureDefinition
    {
        $code = strtoupper(trim($data['code']));

        if ($this->featureRepository->findByCode($code) !== null) {
            throw new InvalidArgumentException(sprintf('A feature with code "%s" already exists.', $code));
        }

        $metadata = $this->decodeMetadata($data['metadataJson'] ?? '{}');

        $feature = new FeatureDefinition($code, $data['name'], $data['category'], $data['description'] ?? null, $metadata,);

        $this->featureRepository->save($feature);

        return $feature;
    }

    /**
     * Updates the editable properties of an existing feature.
     *
     * The feature code and configuration schema version are deliberately
     * not editable through this general administration form.
     *
     * @param FeatureDefinition $feature Feature to update.
     * @param array{
     *     name: string,
     *     category: FeatureCategory,
     *     description?: string|null,
     *     metadataJson?: string
     * } $data Validated form data.
     *
     * @throws InvalidArgumentException When domain validation fails.
     * @throws JsonException When metadata contains invalid JSON.
     */
    public function update(FeatureDefinition $feature, array $data): void
    {
        $metadata = $this->decodeMetadata($data['metadataJson'] ?? '{}');

        $feature->rename($data['name']);
        $feature->updateDescription($data['description'] ?? null);
        $feature->changeCategory($data['category']);
        $feature->replaceMetadata($metadata);

        $this->featureRepository->save($feature);
    }

    /**
     * Applies an explicit lifecycle transition.
     *
     * Transitions are delegated to the entity so that its lifecycle
     * invariants remain authoritative.
     *
     * @param FeatureDefinition $feature Target feature.
     * @param string $transition Requested transition identifier.
     *
     * @throws InvalidArgumentException When the transition is unknown
     *                                  or is not allowed by the entity.
     */
    public function transition(FeatureDefinition $feature, string $transition,): void {

        match ($transition) {
            'activate' => $feature->activate(),
            'deprecate' => $feature->deprecate(),
            'archive' => $feature->archive(),
            'return-to-draft' => $feature->returnToDraft(),
            default => throw new InvalidArgumentException('Unknown feature lifecycle transition.'),
        };

        $this->featureRepository->save($feature);
    }

    /**
     * Decodes and validates the JSON metadata submitted by an administrator.
     *
     * The top-level JSON value must be an object. Nested objects and arrays
     * are retained as JSON-compatible values.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException When the top-level JSON value is not an object.
     * @throws JsonException When the JSON syntax is invalid.
     */
    private function decodeMetadata(string $metadataJson): array
    {
        $metadataJson = trim($metadataJson);

        if ($metadataJson === '') {
            $metadataJson = '{}';
        }

        $decoded = json_decode($metadataJson, false, 512, JSON_THROW_ON_ERROR,);

        if (!$decoded instanceof \stdClass) {
            throw new InvalidArgumentException('Feature metadata must be a JSON object.');
        }

        return get_object_vars($decoded);
    }
}
