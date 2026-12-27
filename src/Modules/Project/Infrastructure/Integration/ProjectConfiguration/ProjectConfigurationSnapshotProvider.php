<?php

declare(strict_types=1);

namespace App\Modules\Project\Infrastructure\Integration\ProjectConfiguration;

use App\Modules\Project\Application\Contract\FeatureDefinitionCodeResolverInterface;
use App\Modules\Project\Application\Contract\FeatureParameterCodeResolverInterface;
use App\Modules\Project\Application\Contract\ProjectConfigurationSnapshotProviderInterface;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationWizardService;

/**
 * Provides immutable snapshot data from the ProjectConfiguration module.
 *
 * This adapter translates the existing ProjectConfiguration application
 * state into a deterministic, JSON-compatible structure consumed by
 * the Project revision system.
 *
 * ProjectConfiguration remains the owner of all configuration data.
 */
final readonly class ProjectConfigurationSnapshotProvider implements ProjectConfigurationSnapshotProviderInterface
{
    /**
     * Initializes the snapshot provider.
     *
     * @param ProjectConfigurationWizardService $wizardService
     *        Public application service used to retrieve project configuration.
     */
    public function __construct(
        private ProjectConfigurationWizardService $wizardService,
        private FeatureDefinitionCodeResolverInterface $featureCodeResolver,
        private FeatureParameterCodeResolverInterface $parameterCodeResolver,
    ) {
    }

    /**
     * Creates a deterministic configuration snapshot for a project.
     *
     * The snapshot includes selected features, configuration statuses,
     * schema versions, parameter values and device assignments.
     *
     * Collections are sorted to ensure that equivalent configurations
     * produce consistent revision snapshot data.
     *
     * @param string $projectId Project UUID.
     *
     * @return array<string, mixed> JSON-compatible configuration snapshot.
     */
    public function createSnapshot(string $projectId): array
    {
        $state = $this->wizardService->getState($projectId);

        $configurations = $state->getConfigurations();

        $features = [];

        foreach ($configurations as $configuration) {
            $parameters = [];

            foreach ($configuration->getParameterValues() as $parameter) {

                $parameterDefinitionId = $parameter->getParameterDefinitionId();

                $parameters[] = [
                    'parameter_definition_id' => $parameterDefinitionId,
                    'parameter_code' => $this->parameterCodeResolver->resolveCode(
                        $parameterDefinitionId,
                    ),
                    'value' => $parameter->getValue(),
                ];
            }

            usort($parameters, static fn (array $a, array $b): int => strcmp($a['parameter_definition_id'], $b['parameter_definition_id'],),);

            $deviceAssignments = [];

            foreach ($configuration->getDeviceAssignments() as $assignment) {
                $deviceAssignments[] = [
                    'device_id' => $assignment->getDeviceId(),
                    'role' => $assignment->getRole()->value,
                    'active' => $assignment->isActive(),
                ];
            }

            usort($deviceAssignments, static fn (array $a, array $b): int => strcmp($a['device_id'], $b['device_id']),);

            $featureDefinitionId = $configuration->getFeatureDefinitionId();

            $features[] = [
                'feature_definition_id' => $featureDefinitionId,
                'feature_code' => $this->featureCodeResolver->resolveCode(
                    $featureDefinitionId,
                ),
                'configuration_schema_version' => $configuration->getConfigurationSchemaVersion(),
                'status' => $configuration->getStatus()->value,
                'position' => $configuration->getPosition(),
                'parameters' => $parameters,
                'device_assignments' => $deviceAssignments,
            ];
        }

        usort($features, static fn (array $a, array $b): int => ($a['position'] <=> $b['position']) ?: strcmp($a['feature_definition_id'], $b['feature_definition_id'],),);

        return [
            'schema_version' => 1,
            'project_id' => $projectId,
            'features' => $features,
        ];
    }
}
