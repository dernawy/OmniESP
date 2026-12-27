<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Unit\Domain\Enum;

use App\Modules\Monitoring\Domain\Enum\DiagnosticSeverity;
use PHPUnit\Framework\TestCase;

final class DiagnosticSeverityTest extends TestCase
{
    public function testInfoDoesNotRequireAttention(): void
    {
        self::assertFalse(DiagnosticSeverity::INFO->requiresAttention());
        self::assertFalse(DiagnosticSeverity::INFO->isCritical());
        self::assertFalse(DiagnosticSeverity::INFO->isErrorOrAbove());
    }

    public function testWarningRequiresAttention(): void
    {
        self::assertTrue(DiagnosticSeverity::WARNING->requiresAttention());
        self::assertFalse(DiagnosticSeverity::WARNING->isCritical());
        self::assertFalse(DiagnosticSeverity::WARNING->isErrorOrAbove());
    }

    public function testErrorRequiresAttentionAndIsErrorOrAbove(): void
    {
        self::assertTrue(DiagnosticSeverity::ERROR->requiresAttention());
        self::assertFalse(DiagnosticSeverity::ERROR->isCritical());
        self::assertTrue(DiagnosticSeverity::ERROR->isErrorOrAbove());
    }

    public function testCriticalRequiresAttentionAndIsCritical(): void
    {
        self::assertTrue(DiagnosticSeverity::CRITICAL->requiresAttention());
        self::assertTrue(DiagnosticSeverity::CRITICAL->isCritical());
        self::assertTrue(DiagnosticSeverity::CRITICAL->isErrorOrAbove());
    }
}
