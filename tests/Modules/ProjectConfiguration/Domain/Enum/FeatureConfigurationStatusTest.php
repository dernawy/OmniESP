<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Domain\Enum;

use App\Modules\ProjectConfiguration\Domain\Enum\FeatureConfigurationStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the lifecycle rules of feature configurations.
 */
final class FeatureConfigurationStatusTest extends TestCase
{
    /**
     * Ensures only draft and invalid configurations can be edited.
     */
    #[DataProvider('editableStatusProvider')]
    public function testEditableStatuses(
        FeatureConfigurationStatus $status,
        bool $expected,
    ): void {
        self::assertSame($expected, $status->isEditable());
    }

    /**
     * Supplies the expected editability of every lifecycle state.
     *
     * @return iterable<string, array{FeatureConfigurationStatus, bool}>
     */
    public static function editableStatusProvider(): iterable
    {
        yield 'draft is editable' => [FeatureConfigurationStatus::DRAFT, true];
        yield 'invalid is editable' => [FeatureConfigurationStatus::INVALID, true];
        yield 'valid is not editable' => [FeatureConfigurationStatus::VALID, false];
        yield 'ready is not editable' => [FeatureConfigurationStatus::READY, false];
    }

    /**
     * Ensures valid and ready configurations are considered valid.
     */
    public function testValidStatuses(): void
    {
        self::assertTrue(FeatureConfigurationStatus::VALID->isValid());
        self::assertTrue(FeatureConfigurationStatus::READY->isValid());
        self::assertFalse(FeatureConfigurationStatus::DRAFT->isValid());
        self::assertFalse(FeatureConfigurationStatus::INVALID->isValid());
    }

    /**
     * Ensures only the ready state is considered ready.
     */
    public function testReadyStatus(): void
    {
        self::assertTrue(FeatureConfigurationStatus::READY->isReady());
        self::assertFalse(FeatureConfigurationStatus::VALID->isReady());
        self::assertFalse(FeatureConfigurationStatus::DRAFT->isReady());
        self::assertFalse(FeatureConfigurationStatus::INVALID->isReady());
    }
}
