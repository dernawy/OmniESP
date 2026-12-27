<?php


declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDependency;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureDependencyType;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDependencyRepositoryInterface;
use DomainException;
use InvalidArgumentException;

/**
 * Coordinates the administrative creation, modification and deletion
 * of relationships between FeatureCatalog feature definitions.
 *
 * This service manages catalog-level dependency metadata only. It does not
 * assign features to projects or devices and does not perform hardware checks.
 */
final class FeatureDependencyManagementService
{
    public function __construct(private readonly FeatureDependencyRepositoryInterface $dependencyRepository, private readonly FeatureDefinitionRepositoryInterface $featureRepository,) {
    }

    /**
     * Creates a dependency relationship between two existing features.
     *
     * @param array<string, mixed> $data Validated form data.
     *
     * @throws DomainException When either feature is missing or the pair already exists.
     * @throws InvalidArgumentException When submitted values are invalid.
     */
    public function create(array $data): FeatureDependency
    {
        $source = $this->getFeature($data['sourceFeature'] ?? null);
        $target = $this->getFeature($data['targetFeature'] ?? null);

        $this->assertPairIsAvailable($source, $target);

        $dependency = new FeatureDependency($source, $target, $this->resolveType($data['type'] ?? null), $this->nullableString($data['description'] ?? null),);

        $this->dependencyRepository->save($dependency);

        return $dependency;
    }

    /**
     * Updates the type and description of an existing dependency.
     *
     * The source and target features are intentionally immutable here.
     * To change either endpoint, remove the existing relationship and
     * create a new one so that its identity and audit history remain clear.
     *
     * @param array<string, mixed> $data Validated form data.
     *
     * @throws DomainException When another dependency already uses the same pair.
     * @throws InvalidArgumentException When submitted values are invalid.
     */
    public function update(FeatureDependency $dependency, array $data): void
    {
        $dependency->changeType($this->resolveType($data['type'] ?? null),);

        $dependency->changeDescription($this->nullableString($data['description'] ?? null),);

        $this->dependencyRepository->save($dependency);
    }

    /**
     * Deletes a dependency relationship from the catalog.
     */
    public function delete(FeatureDependency $dependency): void
    {
        $this->dependencyRepository->remove($dependency);
    }

    /**
     * Resolves a feature from an entity instance or submitted identifier.
     *
     * @throws InvalidArgumentException When the identifier is invalid.
     * @throws DomainException When the feature does not exist.
     */
    private function getFeature(mixed $value): FeatureDefinition
    {
        if ($value instanceof FeatureDefinition) {
            return $value;
        }

        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('A valid feature must be selected.');
        }

        $feature = $this->featureRepository->findById(trim($value));

        if ($feature === null) {
            throw new DomainException('The selected feature could not be found.');
        }

        return $feature;
    }

    /**
     * Ensures that a source/target pair is not already registered.
     *
     * The FeatureDependency entity itself also prevents self-dependencies.
     */
    private function assertPairIsAvailable(FeatureDefinition $source, FeatureDefinition $target,): void {

        if ($source->getCode() === $target->getCode()) {
            throw new DomainException('A feature cannot depend on itself.');
        }

        if ($this->dependencyRepository->findBetweenFeatures($source, $target) !== null) {
            throw new DomainException('A relationship already exists between these two features.',);
        }
    }

    /**
     * Converts submitted enum data into a FeatureDependencyType.
     *
     * @throws InvalidArgumentException When the type is unsupported.
     */
    private function resolveType(mixed $value): FeatureDependencyType
    {
        if ($value instanceof FeatureDependencyType) {
            return $value;
        }

        if (is_string($value)) {
            $type = FeatureDependencyType::tryFrom($value);

            if ($type !== null) {
                return $type;
            }
        }

        throw new InvalidArgumentException('Select a valid dependency type.');
    }

    /**
     * Normalizes an optional description.
     *
     * @throws InvalidArgumentException When the submitted value is not a string.
     */
    private function nullableString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_string($value)) {
            throw new InvalidArgumentException('The description must be text.');
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
