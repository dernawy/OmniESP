<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Application\DTO;

use App\Modules\ProjectConfiguration\Application\DTO\ProjectConfigurationWizardState;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Tests the read-only state exposed to the configuration wizard.
 */
final class ProjectConfigurationWizardStateTest extends TestCase
{
    public function testInitialStateHasNoConfigurationsOrValidationResult(): void
    {
        $projectId = Uuid::v7()->toRfc4122();

        $state = new ProjectConfigurationWizardState(
            $projectId,
            [],
        );

        self::assertSame($projectId, $state->getProjectId());
        self::assertSame([], $state->getConfigurations());
        self::assertFalse($state->hasSelectedFeatures());
        self::assertFalse($state->hasValidationResult());
        self::assertNull($state->getValidationResult());
        self::assertFalse($state->isValid());
    }
}
