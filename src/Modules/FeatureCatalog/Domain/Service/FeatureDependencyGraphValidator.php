<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Domain\Service;

use App\Modules\FeatureCatalog\Domain\Entity\FeatureDependency;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureDependencyType;
use DomainException;

/**
 * Validates the graph of feature dependencies.
 *
 * Required dependencies form a directed graph:
 *
 *     Feature A -> Feature B -> Feature C
 *
 * A circular required dependency is invalid because it creates a chain
 * in which features ultimately require themselves.
 *
 * Recommended and incompatible relationships are not considered
 * dependency-graph edges for cycle detection.
 */
final class FeatureDependencyGraphValidator
{
    /**
     * Finds a circular chain of required dependencies.
     *
     * Returns the feature codes forming the cycle, including the repeated
     * first feature at the end of the returned list.
     *
     * Returns null when no cycle exists.
     *
     * @param iterable<FeatureDependency> $dependencies
     *
     * @return list<string>|null
     */
    public function findRequiredDependencyCycle(iterable $dependencies): ?array {

        $graph = [];

        foreach ($dependencies as $dependency) {
            if ($dependency->getType() !== FeatureDependencyType::REQUIRED) {
                continue;
            }

            $sourceCode = $dependency->getSourceFeature()->getCode();
            $targetCode = $dependency->getTargetFeature()->getCode();

            $graph[$sourceCode][] = $targetCode;

            // Include target-only nodes so the traversal can handle
            // features that have no outgoing required dependencies.
            $graph[$targetCode] ??= [];
        }

        foreach ($graph as &$targets) {
            sort($targets);
        }

        unset($targets);

        $state = [];
        $stack = [];
        $stackPositions = [];

        /**
         * Traverses the dependency graph using depth-first search.
         *
         * State values:
         * - 0: not visited
         * - 1: currently being visited
         * - 2: completely visited
         *
         * Encountering a node in state 1 identifies a cycle.
         *
         * @param string $featureCode Current feature code.
         *
         * @return list<string>|null The detected cycle, if any.
         */
        $visit = function (string $featureCode) use (&$visit, &$state, &$stack, &$stackPositions, $graph): ?array {

            $state[$featureCode] = 1;

            $stackPositions[$featureCode] = count($stack);
            $stack[] = $featureCode;

            foreach ($graph[$featureCode] ?? [] as $targetCode) {
                $targetState = $state[$targetCode] ?? 0;

                if ($targetState === 1) {
                    $cycleStart = $stackPositions[$targetCode];

                    return [...array_slice($stack, $cycleStart), $targetCode,];
                }

                if ($targetState === 0) {
                    $cycle = $visit($targetCode);

                    if ($cycle !== null) {
                        return $cycle;
                    }
                }
            }

            array_pop($stack);
            unset($stackPositions[$featureCode]);

            $state[$featureCode] = 2;

            return null;
        };

        $featureCodes = array_keys($graph);
        sort($featureCodes);

        foreach ($featureCodes as $featureCode) {
            if (($state[$featureCode] ?? 0) !== 0) {
                continue;
            }

            $cycle = $visit($featureCode);

            if ($cycle !== null) {
                return $cycle;
            }
        }

        return null;
    }

    /**
     * Throws an exception when the required dependency graph contains a cycle.
     *
     * @param iterable<FeatureDependency> $dependencies
     *
     * @throws DomainException When a circular dependency is detected.
     */
    public function assertNoRequiredDependencyCycles(iterable $dependencies): void {

        $cycle = $this->findRequiredDependencyCycle($dependencies);

        if ($cycle === null) {
            return;
        }

        throw new DomainException(
            sprintf('Circular required feature dependency detected: %s.', implode(' -> ', $cycle))
        );
    }
}
