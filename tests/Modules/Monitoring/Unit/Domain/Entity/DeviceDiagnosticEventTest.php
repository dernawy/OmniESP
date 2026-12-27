<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Unit\Domain\Entity;

use App\Modules\Monitoring\Domain\Entity\DeviceDiagnosticEvent;
use App\Modules\Monitoring\Domain\Enum\DiagnosticSeverity;
use PHPUnit\Framework\TestCase;

final class DeviceDiagnosticEventTest extends TestCase
{
    private const DEVICE_ID = '01912345-6789-7abc-8def-012345678901';

    public function testItCreatesADiagnosticEvent(): void
    {
        $occurredAt = new \DateTimeImmutable('2026-12-18 10:00:00 UTC');
        $receivedAt = new \DateTimeImmutable('2026-12-18 10:00:05 UTC');

        $event = DeviceDiagnosticEvent::create(
            self::DEVICE_ID,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            'Device connection was lost.',
            $occurredAt,
            $receivedAt,
        );

        self::assertNotEmpty($event->getId());
        self::assertSame(self::DEVICE_ID, $event->getDeviceId());
        self::assertSame('CONNECTION_LOST', $event->getEventCode());
        self::assertSame(DiagnosticSeverity::ERROR, $event->getSeverity());
        self::assertSame('Device connection was lost.', $event->getMessage());
        self::assertSame($occurredAt, $event->getOccurredAt());
        self::assertSame($receivedAt, $event->getReceivedAt());
        self::assertFalse($event->isResolved());
        self::assertNull($event->getResolvedAt());
    }

    public function testItRejectsAnInvalidDeviceIdentifier(): void
    {
        $this->expectException(\DomainException::class);

        DeviceDiagnosticEvent::create(
            'invalid-device-id',
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            'Device connection was lost.',
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsAnInvalidEventCode(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeviceDiagnosticEvent::create(
            self::DEVICE_ID,
            'invalid event code',
            DiagnosticSeverity::ERROR,
            'Device connection was lost.',
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsAnEmptyMessage(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeviceDiagnosticEvent::create(
            self::DEVICE_ID,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            '   ',
            new \DateTimeImmutable(),
        );
    }

    public function testItRejectsAMessageLongerThanFiveThousandCharacters(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        DeviceDiagnosticEvent::create(
            self::DEVICE_ID,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            str_repeat('a', 5001),
            new \DateTimeImmutable(),
        );
    }

    public function testItCanResolveAnEvent(): void
    {
        $occurredAt = new \DateTimeImmutable('2026-12-18 10:00:00 UTC');
        $resolvedAt = new \DateTimeImmutable('2026-12-18 10:05:00 UTC');

        $event = DeviceDiagnosticEvent::create(
            self::DEVICE_ID,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            'Device connection was lost.',
            $occurredAt,
        );

        $event->resolve($resolvedAt);

        self::assertTrue($event->isResolved());
        self::assertSame($resolvedAt, $event->getResolvedAt());
    }

    public function testItRejectsResolvingAnEventTwice(): void
    {
        $event = DeviceDiagnosticEvent::create(
            self::DEVICE_ID,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            'Device connection was lost.',
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
        );

        $event->resolve(
            new \DateTimeImmutable('2026-12-18 10:05:00 UTC'),
        );

        $this->expectException(\DomainException::class);

        $event->resolve(
            new \DateTimeImmutable('2026-12-18 10:06:00 UTC'),
        );
    }

    public function testItRejectsAResolutionBeforeTheEventOccurred(): void
    {
        $event = DeviceDiagnosticEvent::create(
            self::DEVICE_ID,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            'Device connection was lost.',
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
        );

        $this->expectException(\DomainException::class);

        $event->resolve(
            new \DateTimeImmutable('2026-12-18 09:59:00 UTC'),
        );
    }
}
