<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDependency;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureCompatibilityIssueSeverity;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureDependencyType;
use App\Modules\FeatureCatalog\Domain\ValueObject\FeatureCompatibilityIssue;
use InvalidArgumentException;

/**
 * Validates compatibility between a collection of feature definitions.
 *
 * The validator checks:
 *
 * - Required features.
 * - Incompatible feature combinations.
 * - Recommended features.
 * - Circular required dependencies within the selected feature set.
 *
 * This service does not persist feature assignments and does not depend
 * on the ProjectConfiguration module.
 */
final class FeatureSetCompatibilityValidator
{
    /**
     * Creates the validator with its graph-validation dependency.
     */
    public function __construct(private readonly FeatureDependencyGraphValidator $graphValidator) {
    }

    /**
     * Validates a collection of selected feature definitions.
     *
     * Each feature is identified by its unique feature code.
     *
     * The dependency collection should contain the relationships relevant
     * to the catalog being validated.
     *
     * @param iterable<FeatureDefinition> $selectedFeatures
     * @param iterable<FeatureDependency> $dependencies
     *
     * @return list<FeatureCompatibilityIssue>
     *
     * @throws InvalidArgumentException When the selected collection contains
     *                                  duplicate feature codes or invalid items.
     */
    public function validate(iterable $selectedFeatures, iterable $dependencies): array {

        $selectedByCode = [];

        foreach ($selectedFeatures as $feature) {
            if (!$feature instanceof FeatureDefinition) {
                throw new InvalidArgumentException('Every selected item must be a FeatureDefinition.');
            }

            $code = $feature->getCode();

            if (isset($selectedByCode[$code])) {
                throw new InvalidArgumentException(
                    sprintf('Feature "%s" was supplied more than once.', $code));
            }

            $selectedByCode[$code] = $feature;
        }

        $dependencyList = [];

        foreach ($dependencies as $dependency) {
            if (!$dependency instanceof FeatureDependency) {
                throw new InvalidArgumentException('Every dependency item must be a FeatureDependency.');
            }

            $dependencyList[] = $dependency;
        }

        $issues = [];

        /*
         * Keep only relationships whose source feature is selected.
         *
         * A dependency from an unselected feature does not affect the
         * compatibility of the current feature set.
         */
        $selectedSourceDependencies = array_filter($dependencyList, static fn (FeatureDependency $dependency): bool => isset($selectedByCode[$dependency->getSourceFeature()->getCode()]));

        foreach ($selectedSourceDependencies as $dependency) {

            $sourceCode = $dependency->getSourceFeature()->getCode();
            $targetCode = $dependency->getTargetFeature()->getCode();

            $targetIsSelected = isset($selectedByCode[$targetCode]);

            if ($dependency->getType() === FeatureDependencyType::REQUIRED && !$targetIsSelected) {
                $issues[] = new FeatureCompatibilityIssue(
                    code: 'REQUIRED_FEATURE_MISSING',
                    severity: FeatureCompatibilityIssueSeverity::ERROR,
                    sourceFeatureCode: $sourceCode,
                    relatedFeatureCode: $targetCode,
                    message: sprintf('Feature "%s" requires feature "%s".', $sourceCode, $targetCode)
                );

                continue;
            }

            if ($dependency->getType() === FeatureDependencyType::INCOMPATIBLE && $targetIsSelected) {
                $issues[] = new FeatureCompatibilityIssue(
                    code: 'INCOMPATIBLE_FEATURE_SELECTED',
                    severity: FeatureCompatibilityIssueSeverity::ERROR,
                    sourceFeatureCode: $sourceCode,
                    relatedFeatureCode: $targetCode,
                    message: sprintf('Feature "%s" is incompatible with feature "%s".', $sourceCode, $targetCode)
                );

                continue;
            }

            if ($dependency->getType() === FeatureDependencyType::RECOMMENDED && !$targetIsSelected) {
                $issues[] = new FeatureCompatibilityIssue(
                    code: 'RECOMMENDED_FEATURE_MISSING',
                    severity: FeatureCompatibilityIssueSeverity::WARNING,
                    sourceFeatureCode: $sourceCode,
                    relatedFeatureCode: $targetCode,
                    message: sprintf('Feature "%s" recommends feature "%s".', $sourceCode, $targetCode)
                );
            }
        }

        /*
         * Cycle detection is restricted to required dependencies
         * between features that are both selected.
         *
         * Missing required features are already reported separately.
         */
        $selectedRequiredDependencies = array_filter($dependencyList, static fn (FeatureDependency $dependency): bool => $dependency->getType() === FeatureDependencyType::REQUIRED && isset($selectedByCode[$dependency->getSourceFeature()->getCode()]) && isset($selectedByCode[$dependency->getTargetFeature()->getCode()]));

        $cycle = $this->graphValidator->findRequiredDependencyCycle($selectedRequiredDependencies);

        if ($cycle !== null) {

            $issues[] = new FeatureCompatibilityIssue(
                code: 'REQUIRED_DEPENDENCY_CYCLE',
                severity: FeatureCompatibilityIssueSeverity::ERROR,
                sourceFeatureCode: $cycle[0],
                relatedFeatureCode: $cycle[1] ?? null,
                message: sprintf('The selected features contain a circular required dependency: %s.', implode(' -> ', $cycle))
            );
        }

        return $issues;
    }

    /**
     * Determines whether a feature collection has any blocking issues.
     *
     * @param iterable<FeatureCompatibilityIssue> $issues
     */
    public function hasBlockingIssues(iterable $issues): bool
    {
        foreach ($issues as $issue) {
            if (!$issue instanceof FeatureCompatibilityIssue) {
                throw new InvalidArgumentException('Every issue must be a FeatureCompatibilityIssue.');
            }

            if ($issue->isBlocking()) {
                return true;
            }
        }

        return false;
    }
}
