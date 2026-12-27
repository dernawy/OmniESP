<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDependencyRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Service\FeatureSetCompatibilityValidator;
use App\Modules\FeatureCatalog\Domain\ValueObject\FeatureCompatibilityIssue;
use App\Modules\ProjectConfiguration\Application\Contract\ProjectReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectFeatureConfigurationRepositoryInterface;
use DomainException;

/**
 * Coordinates compatibility validation for all features selected in a project.
 *
 * FeatureCatalog remains the exclusive owner of feature dependency and
 * incompatibility rules.
 *
 * This service retrieves the selected feature definitions and their
 * associated dependency relationships, then delegates compatibility
 * evaluation to FeatureSetCompatibilityValidator.
 */
final readonly class ProjectFeatureCompatibilityService
{
    /**
     * Creates the project feature compatibility service.
     *
     * @param ProjectFeatureConfigurationRepositoryInterface $configurationRepository
     *        Repository providing the project's selected feature configurations.
     * @param FeatureDefinitionRepositoryInterface $featureRepository
     *        Repository providing authoritative feature definitions.
     * @param FeatureDependencyRepositoryInterface $dependencyRepository
     *        Repository providing feature dependency relationships.
     * @param ProjectReferenceValidatorInterface $projectReferenceValidator
     *        Contract used to verify that the project exists.
     * @param FeatureSetCompatibilityValidator $compatibilityValidator
     *        FeatureCatalog service responsible for compatibility evaluation.
     */
    public function __construct(
        private ProjectFeatureConfigurationRepositoryInterface $configurationRepository,
        private FeatureDefinitionRepositoryInterface $featureRepository,
        private FeatureDependencyRepositoryInterface $dependencyRepository,
        private ProjectReferenceValidatorInterface $projectReferenceValidator,
        private FeatureSetCompatibilityValidator $compatibilityValidator,
    ) {
    }

    /**
     * Validates all features selected for a project.
     *
     * Retrieves the selected feature definitions and all dependency
     * relationships originating from those features.
     *
     * The complete collections are passed to FeatureCatalog, which evaluates
     * missing required features, incompatible selections, recommendations,
     * and required dependency cycles.
     *
     * @param string $projectId Project identifier.
     *
     * @return list<FeatureCompatibilityIssue> Compatibility issues reported
     *         by FeatureCatalog. An empty list means no issues were detected.
     *
     * @throws DomainException If the project does not exist or a selected
     *                         configuration references a missing feature.
     */
    public function validateProjectFeatures(string $projectId): array
    {
        $this->projectReferenceValidator->assertExists($projectId);

        $configurations = $this->configurationRepository->findByProject($projectId);

        /** @var list<FeatureDefinition> $selectedFeatures */
        $selectedFeatures = [];

        foreach ($configurations as $configuration) {

            $featureId = $configuration->getFeatureDefinitionId();

            $feature = $this->featureRepository->findById($featureId);

            if ($feature === null) {
                throw new DomainException(sprintf('Feature definition "%s" referenced by project configuration "%s" was not found.', $featureId, $configuration->getId(),));
            }

            $selectedFeatures[] = $feature;
        }

        /*
         * Retrieve dependencies originating from every selected feature.
         *
         * Each selected feature is visited once, and each dependency belongs
         * to exactly one source feature, so appending these results does not
         * introduce duplicate relationships through this retrieval process.
         *
         * Dependencies originating from unselected features are deliberately
         * excluded because they do not affect this selected feature set.
         */

        $dependencies = [];

        foreach ($selectedFeatures as $feature) {

            foreach ($this->dependencyRepository->findBySourceFeature($feature) as $dependency) {
                $dependencies[] = $dependency;
            }
        }

        return $this->compatibilityValidator->validate($selectedFeatures, $dependencies,);
    }
}
