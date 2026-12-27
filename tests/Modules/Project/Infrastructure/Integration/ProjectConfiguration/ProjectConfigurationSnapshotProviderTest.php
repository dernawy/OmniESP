<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Infrastructure\Integration\ProjectConfiguration;

use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDependencyRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Service\FeatureDependencyGraphValidator;
use App\Modules\FeatureCatalog\Domain\Service\FeatureSetCompatibilityValidator;
use App\Modules\Project\Application\Contract\FeatureDefinitionCodeResolverInterface;
use App\Modules\Project\Application\Contract\FeatureParameterCodeResolverInterface;
use App\Modules\Project\Infrastructure\Integration\ProjectConfiguration\ProjectConfigurationSnapshotProvider;
use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Service\FeatureDeviceAssignmentManagementService;
use App\Modules\ProjectConfiguration\Application\Service\FeatureParameterValueManagementService;
use App\Modules\ProjectConfiguration\Application\Service\FeatureSelectionManagementService;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationLifecycleService;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationValidationService;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationWizardService;
use App\Modules\ProjectConfiguration\Application\Service\ProjectFeatureCompatibilityService;
use App\Modules\ProjectConfiguration\Domain\Entity\FeatureParameterValue;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectFeatureConfiguration;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectFeatureConfigurationRepositoryInterface;
use App\Modules\ProjectConfiguration\Application\Contract\ProjectReferenceValidatorInterface;
use PHPUnit\Framework\TestCase;

final class ProjectConfigurationSnapshotProviderTest extends TestCase
{
    private ProjectConfigurationSnapshotProvider $provider;

    private ProjectFeatureConfigurationRepositoryInterface $configurationRepository;

    protected function setUp(): void
    {
        $this->configurationRepository = $this->createMock(
            ProjectFeatureConfigurationRepositoryInterface::class,
        );

        $featureRepository = $this->createMock(
            FeatureDefinitionRepositoryInterface::class,
        );

        $parameterRepository = $this->createMock(
            FeatureParameterDefinitionRepositoryInterface::class,
        );

        $dependencyRepository = $this->createMock(
            FeatureDependencyRepositoryInterface::class,
        );

        $projectValidator = $this->createMock(
            ProjectReferenceValidatorInterface::class,
        );

        $deviceValidator = $this->createMock(
            DeviceReferenceValidatorInterface::class,
        );

        $graphValidator = new FeatureDependencyGraphValidator();

        $compatibilityValidator = new FeatureSetCompatibilityValidator(
            $graphValidator,
        );

        $compatibilityService = new ProjectFeatureCompatibilityService(
            $this->configurationRepository,
            $featureRepository,
            $dependencyRepository,
            $projectValidator,
            $compatibilityValidator,
        );

        $validationService = new ProjectConfigurationValidationService(
            $this->configurationRepository,
            $featureRepository,
            $parameterRepository,
            $deviceValidator,
            $compatibilityService,
            $compatibilityValidator,
        );

        $featureSelectionService = new FeatureSelectionManagementService(
            $this->configurationRepository,
            $featureRepository,
            $projectValidator,
        );

        $parameterValueService = new FeatureParameterValueManagementService(
            $this->configurationRepository,
            $featureRepository,
            $parameterRepository,
        );

        $deviceAssignmentService = new FeatureDeviceAssignmentManagementService(
            $this->configurationRepository,
            $deviceValidator,
        );

        $lifecycleService = new ProjectConfigurationLifecycleService(
            $this->configurationRepository,
            $validationService,
        );

        $wizardService = new ProjectConfigurationWizardService(
            $this->configurationRepository,
            $featureSelectionService,
            $parameterValueService,
            $deviceAssignmentService,
            $lifecycleService,
        );

        $featureCodeResolver = $this->createMock(
            FeatureDefinitionCodeResolverInterface::class,
        );

        $featureCodeResolver
            ->method('resolveCode')
            ->willReturnMap([
                [
                    '22222222-2222-4222-8222-222222222222',
                    'internet-radio',
                ],
            ]);

        $parameterCodeResolver = $this->createMock(
            FeatureParameterCodeResolverInterface::class,
        );

        $parameterCodeResolver
            ->method('resolveCode')
            ->willReturnMap([
                [
                    '33333333-3333-4333-8333-333333333333',
                    'stream_url',
                ],
            ]);

        $this->provider = new ProjectConfigurationSnapshotProvider(
            $wizardService,
            $featureCodeResolver,
            $parameterCodeResolver,
        );
    }

    public function testItCreatesAnEmptyConfigurationSnapshot(): void
    {
        $projectId = 'project-123';

        $this->configurationRepository
            ->expects(self::once())
            ->method('findByProject')
            ->with($projectId)
            ->willReturn([]);

        $snapshot = $this->provider->createSnapshot($projectId);

        self::assertSame([
            'schema_version' => 1,
            'project_id' => $projectId,
            'features' => [],
        ], $snapshot);
    }

    public function testItIncludesTheProjectIdInTheSnapshot(): void
    {
        $projectId = 'project-456';

        $this->configurationRepository
            ->method('findByProject')
            ->with($projectId)
            ->willReturn([]);

        $snapshot = $this->provider->createSnapshot($projectId);

        self::assertSame($projectId, $snapshot['project_id']);
    }

    public function testItIncludesTheSnapshotSchemaVersion(): void
    {
        $projectId = 'project-789';

        $this->configurationRepository
            ->method('findByProject')
            ->willReturn([]);

        $snapshot = $this->provider->createSnapshot($projectId);

        self::assertSame(1, $snapshot['schema_version']);
    }

    public function testItRetrievesConfigurationsForTheRequestedProject(): void
    {
        $projectId = 'project-123';

        $this->configurationRepository
            ->expects(self::once())
            ->method('findByProject')
            ->with($projectId)
            ->willReturn([]);

        $this->provider->createSnapshot($projectId);
    }

    public function testItRejectsAnEmptyProjectIdentifier(): void
    {
        $this->configurationRepository
            ->expects(self::never())
            ->method('findByProject');

        $this->expectException(\DomainException::class);

        $this->provider->createSnapshot('');
    }

    public function testItIncludesStableFeatureAndParameterCodes(): void
    {
        $projectId = '11111111-1111-4111-8111-111111111111';

        $featureDefinitionId = '22222222-2222-4222-8222-222222222222';

        $parameterDefinitionId = '33333333-3333-4333-8333-333333333333';

        $configuration = new ProjectFeatureConfiguration(
            $projectId,
            $featureDefinitionId,
            1,
            0,
        );

        $parameterValue = new FeatureParameterValue(
            $configuration,
            $parameterDefinitionId,
            'https://example.com/radio-stream',
        );

        $configuration->addParameterValue($parameterValue);

        $this->configurationRepository
            ->expects(self::once())
            ->method('findByProject')
            ->with($projectId)
            ->willReturn([$configuration]);

        $snapshot = $this->provider->createSnapshot($projectId);

        self::assertSame(
            [
                'schema_version' => 1,
                'project_id' => $projectId,
                'features' => [
                    [
                        'feature_definition_id' => $featureDefinitionId,
                        'feature_code' => 'internet-radio',
                        'configuration_schema_version' => 1,
                        'status' => 'draft',
                        'position' => 0,
                        'parameters' => [
                            [
                                'parameter_definition_id' => $parameterDefinitionId,
                                'parameter_code' => 'stream_url',
                                'value' => 'https://example.com/radio-stream',
                            ],
                        ],
                        'device_assignments' => [],
                    ],
                ],
            ],
            $snapshot,
        );
    }
}
