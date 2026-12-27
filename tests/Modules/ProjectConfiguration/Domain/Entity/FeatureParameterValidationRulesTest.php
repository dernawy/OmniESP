<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Domain\Entity;

use App\Modules\FeatureCatalog\Domain\Enum\FeatureParameterDataType;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureParameterValidationRules;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Tests reusable feature parameter validation rules.
 */
final class FeatureParameterValidationRulesTest extends TestCase
{
    public function testValidIntegerPassesNumericBounds(): void
    {
        $rules = FeatureParameterValidationRules::fromArray(
            ['min' => 1, 'max' => 10],
            FeatureParameterDataType::INTEGER,
        );

        $rules->validate(5);

        self::assertTrue(true);
    }

    public function testIntegerBelowMinimumIsRejected(): void
    {
        $rules = FeatureParameterValidationRules::fromArray(
            ['min' => 1, 'max' => 10],
            FeatureParameterDataType::INTEGER,
        );

        $this->expectException(InvalidArgumentException::class);

        $rules->validate(0);
    }

    public function testValidStringPassesLengthRules(): void
    {
        $rules = FeatureParameterValidationRules::fromArray(
            ['minLength' => 3, 'maxLength' => 10],
            FeatureParameterDataType::STRING,
        );

        $rules->validate('radio');
        self::assertTrue(true);
    }

    public function testStringShorterThanMinimumIsRejected(): void
    {
        $rules = FeatureParameterValidationRules::fromArray(
            ['minLength' => 3],
            FeatureParameterDataType::STRING,
        );

        $this->expectException(InvalidArgumentException::class);

        $rules->validate('ab');
    }

    public function testStringMustMatchPattern(): void
    {
        $rules = FeatureParameterValidationRules::fromArray(
            ['pattern' => '/^[a-z0-9_-]+$/'],
            FeatureParameterDataType::STRING,
        );

        $rules->validate('radio_station_1');

        $this->expectException(InvalidArgumentException::class);

        $rules->validate('Invalid Value!');
    }

    public function testInvalidRuleBoundsAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        FeatureParameterValidationRules::fromArray(
            ['min' => 10, 'max' => 1],
            FeatureParameterDataType::INTEGER,
        );
    }

    public function testJsonValueMustBeJsonCompatible(): void
    {
        $rules = FeatureParameterValidationRules::fromArray(
            [],
            FeatureParameterDataType::JSON,
        );

        $this->expectException(\InvalidArgumentException::class);

        $rules->validate(INF);
    }
}
