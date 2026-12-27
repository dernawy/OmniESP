<?php

declare(strict_types=1);

namespace App\Tests\Modules\Hardware\Unit\Domain\ValueObject;

use App\Modules\Hardware\Domain\Enum\HardwareValidationLevel;
use App\Modules\Hardware\Domain\Enum\HardwareValidationMoment;
use App\Modules\Hardware\Domain\Enum\HardwareValidationSeverity;
use App\Modules\Hardware\Domain\ValueObject\HardwareValidationIssue;
use App\Modules\Hardware\Domain\ValueObject\HardwareValidationResult;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class HardwareValidationResultTest extends TestCase
{
    public function testEmptyResultIsValid(): void
    {
        $result = new HardwareValidationResult(
            HardwareValidationMoment::BEFORE_BUILD,
            [],
        );

        self::assertTrue($result->isValid());
        self::assertFalse($result->hasWarnings());
        self::assertFalse($result->hasErrors());
        self::assertSame(0, $result->getErrorCount());
        self::assertSame(0, $result->getWarningCount());
        self::assertSame([], $result->getIssues());
    }

    public function testWarningDoesNotMakeResultInvalid(): void
    {
        $warning = new HardwareValidationIssue(
            'hardware.pin.boot_strapping',
            HardwareValidationLevel::PIN,
            HardwareValidationSeverity::WARNING,
            'The selected pin is a boot-strapping pin.',
        );

        $result = new HardwareValidationResult(
            HardwareValidationMoment::DURING_CONFIGURATION,
            [$warning],
        );

        self::assertTrue($result->isValid());
        self::assertTrue($result->hasWarnings());
        self::assertFalse($result->hasErrors());
        self::assertSame(0, $result->getErrorCount());
        self::assertSame(1, $result->getWarningCount());
    }

    public function testErrorMakesResultInvalid(): void
    {
        $error = new HardwareValidationIssue(
            'hardware.pin.reserved',
            HardwareValidationLevel::PIN,
            HardwareValidationSeverity::ERROR,
            'The selected pin is reserved.',
        );

        $result = new HardwareValidationResult(
            HardwareValidationMoment::BEFORE_GENERATION,
            [$error],
        );

        self::assertFalse($result->isValid());
        self::assertTrue($result->hasErrors());
        self::assertSame(1, $result->getErrorCount());
        self::assertSame(0, $result->getWarningCount());
    }

    public function testInformationIssueDoesNotBlockValidation(): void
    {
        $information = new HardwareValidationIssue(
            'hardware.platform.information',
            HardwareValidationLevel::PLATFORM,
            HardwareValidationSeverity::INFO,
            'Platform information.',
        );

        $result = new HardwareValidationResult(
            HardwareValidationMoment::BEFORE_BUILD,
            [$information],
        );

        self::assertTrue($result->isValid());
        self::assertFalse($result->hasWarnings());
        self::assertFalse($result->hasErrors());
    }

    public function testCountsErrorsAndWarningsSeparately(): void
    {
        $issues = [
            new HardwareValidationIssue(
                'hardware.pin.reserved',
                HardwareValidationLevel::PIN,
                HardwareValidationSeverity::ERROR,
                'Reserved pin.',
            ),
            new HardwareValidationIssue(
                'hardware.pin.boot_strapping',
                HardwareValidationLevel::PIN,
                HardwareValidationSeverity::WARNING,
                'Boot-strapping pin.',
            ),
            new HardwareValidationIssue(
                'hardware.resource.conflict',
                HardwareValidationLevel::RESOURCE,
                HardwareValidationSeverity::ERROR,
                'Resource conflict.',
            ),
        ];

        $result = new HardwareValidationResult(
            HardwareValidationMoment::BEFORE_BUILD,
            $issues,
        );

        self::assertSame(2, $result->getErrorCount());
        self::assertSame(1, $result->getWarningCount());
    }

    public function testFiltersIssuesByValidationLevel(): void
    {
        $pinIssue = new HardwareValidationIssue(
            'hardware.pin.reserved',
            HardwareValidationLevel::PIN,
            HardwareValidationSeverity::ERROR,
            'Reserved pin.',
        );

        $resourceIssue = new HardwareValidationIssue(
            'hardware.resource.conflict',
            HardwareValidationLevel::RESOURCE,
            HardwareValidationSeverity::ERROR,
            'Resource conflict.',
        );

        $result = new HardwareValidationResult(
            HardwareValidationMoment::BEFORE_BUILD,
            [$pinIssue, $resourceIssue],
        );

        self::assertSame(
            [$pinIssue],
            $result->getIssuesForLevel(HardwareValidationLevel::PIN),
        );

        self::assertSame(
            [$resourceIssue],
            $result->getIssuesForLevel(HardwareValidationLevel::RESOURCE),
        );

        self::assertSame(
            [],
            $result->getIssuesForLevel(HardwareValidationLevel::PLATFORM),
        );
    }

    public function testPreservesValidationMoment(): void
    {
        $result = new HardwareValidationResult(
            HardwareValidationMoment::BEFORE_GENERATION,
            [],
        );

        self::assertSame(
            HardwareValidationMoment::BEFORE_GENERATION,
            $result->getMoment(),
        );
    }
}
