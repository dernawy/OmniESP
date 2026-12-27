<?php

declare(strict_types=1);

namespace App\Tests\Modules\Project\Infrastructure\Integration\ProjectConfiguration;

use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDependencyRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Service\FeatureDependencyGraphValidator;
use App\Modules\FeatureCatalog\Domain\Service\FeatureSetCompatibilityValidator;
use App\Modules\Project\Infrastructure\Integration\ProjectConfiguration\ProjectConfigurationPublicationGuard;
use App\Modules\ProjectConfiguration\Application\Contract\DeviceReferenceValidatorInterface;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationLifecycleService;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationValidationService;
use App\Modules\ProjectConfiguration\Application\Service\ProjectFeatureCompatibilityService;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectFeatureConfigurationRepositoryInterface;
use App\Modules\ProjectConfiguration\Application\Contract\ProjectReferenceValidatorInterface;
use PHPUnit\Framework\TestCase;

final class ProjectConfigurationPublicationGuardTest extends TestCase
{
    private ProjectConfigurationPublicationGuard $guard;

    private ProjectReferenceValidatorInterface $projectValidator;

    protected function setUp(): void
    {
        $configurationRepository = $this->createMock(
            ProjectFeatureConfigurationRepositoryInterface::class
        );

        $featureRepository = $this->createMock(
            FeatureDefinitionRepositoryInterface::class
        );

        $parameterRepository = $this->createMock(
            FeatureParameterDefinitionRepositoryInterface::class
        );

        $dependencyRepository = $this->createMock(
            FeatureDependencyRepositoryInterface::class
        );

        $this->projectValidator = $this->createMock(
            ProjectReferenceValidatorInterface::class
        );

        $deviceValidator = $this->createMock(
            DeviceReferenceValidatorInterface::class
        );

        $graphValidator = new FeatureDependencyGraphValidator();

        $compatibilityValidator = new FeatureSetCompatibilityValidator(
            $graphValidator
        );

        $compatibilityService = new ProjectFeatureCompatibilityService(
            $configurationRepository,
            $featureRepository,
            $dependencyRepository,
            $this->projectValidator,
            $compatibilityValidator
        );

        $validationService = new ProjectConfigurationValidationService(
            $configurationRepository,
            $featureRepository,
            $parameterRepository,
            $deviceValidator,
            $compatibilityService,
            $compatibilityValidator
        );

        $lifecycleService = new ProjectConfigurationLifecycleService(
            $configurationRepository,
            $validationService
        );

        $this->guard = new ProjectConfigurationPublicationGuard(
            $lifecycleService
        );
    }

    public function testItAllowsPublicationWhenConfigurationIsValid(): void
    {
        $projectId = '01900000-0000-7000-8000-000000000001';

        $this->projectValidator
            ->expects(self::once())
            ->method('assertExists')
            ->with($projectId);

        $this->guard->assertReadyForPublication($projectId);
    }

    public function testItPropagatesValidationFailures(): void
    {
        $projectId = '01900000-0000-7000-8000-000000000002';

        $this->projectValidator
            ->expects(self::once())
            ->method('assertExists')
            ->with($projectId)
            ->willThrowException(
                new \DomainException('Project does not exist.')
            );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Project does not exist.');

        $this->guard->assertReadyForPublication($projectId);
    }
}
