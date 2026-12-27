<?php

declare(strict_types=1);

namespace App\Tests\Modules\ProjectConfiguration\Domain\Enum;

use App\Modules\ProjectConfiguration\Domain\Enum\ConfigurationTemplateStatus;
use PHPUnit\Framework\TestCase;

/**
 * Tests configuration template lifecycle status rules.
 */
final class ConfigurationTemplateStatusTest extends TestCase
{
    public function testOnlyActiveTemplatesAreSelectable(): void
    {
        self::assertTrue(ConfigurationTemplateStatus::ACTIVE->isSelectable());
        self::assertFalse(ConfigurationTemplateStatus::DRAFT->isSelectable());
        self::assertFalse(ConfigurationTemplateStatus::ARCHIVED->isSelectable());
    }

    public function testOnlyDraftTemplatesAreEditable(): void
    {
        self::assertTrue(ConfigurationTemplateStatus::DRAFT->isEditable());
        self::assertFalse(ConfigurationTemplateStatus::ACTIVE->isEditable());
        self::assertFalse(ConfigurationTemplateStatus::ARCHIVED->isEditable());
    }
}
