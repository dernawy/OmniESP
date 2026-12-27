<?php

declare(strict_types=1);

namespace App\Tests\Modules\Hardware\Unit\Domain\Service;

use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Enum\HardwarePlatformType;
use App\Modules\Hardware\Domain\Enum\HardwareSupportLevel;
use App\Modules\Hardware\Domain\Enum\HardwareValidationLevel;
use App\Modules\Hardware\Domain\Enum\HardwareValidationMoment;
use App\Modules\Hardware\Domain\Service\HardwareCompatibilityValidator;
use App\Modules\Hardware\Domain\ValueObject\HardwareCompatibilityContext;
use PHPUnit\Framework\TestCase;

final class HardwareCompatibilityValidatorTest extends TestCase
{
    public function testSupportedModelWithNoSelectionsIsValid(): void
    {
        $model = $this->createHardwareModel(
            HardwareSupportLevel::SUPPORTED,
        );

        $context = new HardwareCompatibilityContext(
            'project-001',
            $model,
        );

        $validator = new HardwareCompatibilityValidator();

        $result = $validator->validate(
            $context,
            HardwareValidationMoment::BEFORE_BUILD,
        );

        self::assertTrue($result->isValid());
        self::assertFalse($result->hasWarnings());
        self::assertFalse($result->hasErrors());
        self::assertSame([], $result->getIssues());
        self::assertSame(
            HardwareValidationMoment::BEFORE_BUILD,
            $result->getMoment(),
        );
    }

    public function testExperimentalModelProducesWarning(): void
    {
        $model = $this->createHardwareModel(
            HardwareSupportLevel::EXPERIMENTAL,
        );

        $context = new HardwareCompatibilityContext(
            'project-001',
            $model,
        );

        $validator = new HardwareCompatibilityValidator();

        $result = $validator->validate(
            $context,
            HardwareValidationMoment::DURING_CONFIGURATION,
        );

        self::assertTrue($result->isValid());
        self::assertTrue($result->hasWarnings());
        self::assertSame(1, $result->getWarningCount());
        self::assertSame(0, $result->getErrorCount());

        $platformIssues = $result->getIssuesForLevel(
            HardwareValidationLevel::PLATFORM,
        );

        self::assertCount(1, $platformIssues);
        self::assertSame(
            'hardware.model.experimental',
            $platformIssues[0]->getCode(),
        );
    }

    public function testInactiveHardwareModelProducesBlockingIssue(): void
    {
        $model = $this->createHardwareModel(
            HardwareSupportLevel::SUPPORTED,
        );
        $model->deactivate();

        $context = new HardwareCompatibilityContext(
            'project-001',
            $model,
        );

        $validator = new HardwareCompatibilityValidator();

        $result = $validator->validate(
            $context,
            HardwareValidationMoment::BEFORE_GENERATION,
        );

        self::assertFalse($result->isValid());
        self::assertTrue($result->hasErrors());

        $platformIssues = $result->getIssuesForLevel(
            HardwareValidationLevel::PLATFORM,
        );

        self::assertNotEmpty($platformIssues);
        self::assertSame(
            'hardware.model.inactive',
            $platformIssues[0]->getCode(),
        );
    }

    public function testInactiveManufacturerProducesBlockingIssue(): void
    {
        $manufacturer = new HardwareManufacturer(
            'espressif',
            'Espressif',
        );

        $family = new HardwareFamily(
            'esp32',
            'ESP32',
            HardwarePlatformType::MICROCONTROLLER,
        );

        // Create the model while its manufacturer is still active.
        $model = new HardwareModel(
            $manufacturer,
            $family,
            'ESP32',
            'ESP32_Board',
            HardwareSupportLevel::SUPPORTED,
        );

        // Deactivate the manufacturer after model creation.
        $manufacturer->deactivate();

        $context = new HardwareCompatibilityContext(
            'project-001',
            $model,
        );

        $validator = new HardwareCompatibilityValidator();

        $result = $validator->validate(
            $context,
            HardwareValidationMoment::BEFORE_BUILD,
        );

        self::assertFalse($result->isValid());

        $platformIssues = $result->getIssuesForLevel(
            HardwareValidationLevel::PLATFORM,
        );

        self::assertNotEmpty($platformIssues);

        self::assertContains(
            'hardware.manufacturer.inactive',
            array_map(
                static fn ($issue): string => $issue->getCode(),
                $platformIssues,
            ),
        );
    }

    public function testRejectsEmptyProjectReferenceInContext(): void
    {
        $model = $this->createHardwareModel(
            HardwareSupportLevel::SUPPORTED,
        );

        $this->expectException(\InvalidArgumentException::class);

        new HardwareCompatibilityContext('   ', $model);
    }

    private function createHardwareModel(
        HardwareSupportLevel $supportLevel,
    ): HardwareModel {
        return new HardwareModel(
            new HardwareManufacturer('espressif', 'Espressif'),
            new HardwareFamily(
                'esp32',
                'ESP32',
                HardwarePlatformType::MICROCONTROLLER,
            ),
            'ESP32',
            'ESP32 Board',
            $supportLevel,
        );
    }
}
