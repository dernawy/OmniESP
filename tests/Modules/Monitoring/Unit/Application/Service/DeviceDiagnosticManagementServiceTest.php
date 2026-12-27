<?php

declare(strict_types=1);

namespace App\Tests\Modules\Monitoring\Unit\Application\Service;

use App\Modules\Monitoring\Application\Service\DeviceDiagnosticManagementService;
use App\Modules\Monitoring\Domain\Entity\DeviceDiagnosticEvent;
use App\Modules\Monitoring\Domain\Enum\DiagnosticSeverity;
use App\Modules\Monitoring\Domain\Repository\DeviceDiagnosticEventRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class DeviceDiagnosticManagementServiceTest extends TestCase
{
    private const DEVICE_ID = '01912345-6789-7abc-8def-012345678901';
    private const EVENT_ID = '01912345-6789-7abc-8def-012345678902';

    public function testItRecordsADiagnosticEvent(): void
    {
        $repository = $this->createMock(DeviceDiagnosticEventRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('save')
            ->with(self::callback(
                static fn (DeviceDiagnosticEvent $event): bool =>
                    $event->getDeviceId() === self::DEVICE_ID
                    && $event->getEventCode() === 'CONNECTION_LOST'
                    && $event->getSeverity() === DiagnosticSeverity::ERROR,
            ));

        $service = new DeviceDiagnosticManagementService($repository);

        $event = $service->recordEvent(
            self::DEVICE_ID,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            'Device connection was lost.',
        );

        self::assertSame(self::DEVICE_ID, $event->getDeviceId());
        self::assertSame('CONNECTION_LOST', $event->getEventCode());
        self::assertSame(DiagnosticSeverity::ERROR, $event->getSeverity());
    }

    public function testItRejectsAnInvalidDeviceIdentifier(): void
    {
        $repository = $this->createMock(DeviceDiagnosticEventRepositoryInterface::class);

        $service = new DeviceDiagnosticManagementService($repository);

        $this->expectException(\InvalidArgumentException::class);

        $service->recordEvent(
            'invalid-device-id',
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            'Device connection was lost.',
        );
    }

    public function testItRejectsAnEventOccurredTooFarInTheFuture(): void
    {
        $repository = $this->createMock(DeviceDiagnosticEventRepositoryInterface::class);

        $service = new DeviceDiagnosticManagementService($repository);

        $receivedAt = new \DateTimeImmutable('2026-12-18 10:00:00 UTC');
        $occurredAt = new \DateTimeImmutable('2026-12-18 10:10:00 UTC');

        $this->expectException(\InvalidArgumentException::class);

        $service->recordEvent(
            self::DEVICE_ID,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            'Device connection was lost.',
            $occurredAt,
            $receivedAt,
        );
    }

    public function testItReturnsAnEventByIdentifier(): void
    {
        $event = $this->createEvent();

        $repository = $this->createMock(DeviceDiagnosticEventRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findById')
            ->with(self::EVENT_ID)
            ->willReturn($event);

        $service = new DeviceDiagnosticManagementService($repository);

        self::assertSame($event, $service->getEvent(self::EVENT_ID));
    }

    public function testItThrowsWhenTheRequestedEventDoesNotExist(): void
    {
        $repository = $this->createMock(DeviceDiagnosticEventRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findById')
            ->with(self::EVENT_ID)
            ->willReturn(null);

        $service = new DeviceDiagnosticManagementService($repository);

        $this->expectException(\DomainException::class);

        $service->resolveEvent(self::EVENT_ID);
    }

    public function testItResolvesAnExistingEvent(): void
    {
        $event = $this->createEvent();

        $repository = $this->createMock(DeviceDiagnosticEventRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findById')
            ->with(self::EVENT_ID)
            ->willReturn($event);

        $repository
            ->expects(self::once())
            ->method('save')
            ->with($event);

        $service = new DeviceDiagnosticManagementService($repository);

        $result = $service->resolveEvent(
            self::EVENT_ID,
            new \DateTimeImmutable('2026-12-18 10:05:00 UTC'),
        );

        self::assertSame($event, $result);
        self::assertTrue($event->isResolved());
    }

    public function testItReturnsDeviceEvents(): void
    {
        $event = $this->createEvent();

        $repository = $this->createMock(DeviceDiagnosticEventRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findByDeviceId')
            ->with(self::DEVICE_ID, 20)
            ->willReturn([$event]);

        $service = new DeviceDiagnosticManagementService($repository);

        self::assertSame(
            [$event],
            $service->getDeviceEvents(self::DEVICE_ID, 20),
        );
    }

    public function testItReturnsUnresolvedEvents(): void
    {
        $event = $this->createEvent();

        $repository = $this->createMock(DeviceDiagnosticEventRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findUnresolvedByDeviceId')
            ->with(self::DEVICE_ID, 20)
            ->willReturn([$event]);

        $service = new DeviceDiagnosticManagementService($repository);

        self::assertSame(
            [$event],
            $service->getUnresolvedEvents(self::DEVICE_ID, 20),
        );
    }

    public function testItReturnsEventsBySeverity(): void
    {
        $event = $this->createEvent();

        $repository = $this->createMock(DeviceDiagnosticEventRepositoryInterface::class);

        $repository
            ->expects(self::once())
            ->method('findBySeverity')
            ->with(DiagnosticSeverity::ERROR, 20)
            ->willReturn([$event]);

        $service = new DeviceDiagnosticManagementService($repository);

        self::assertSame(
            [$event],
            $service->getEventsBySeverity(DiagnosticSeverity::ERROR, 20),
        );
    }

    private function createEvent(): DeviceDiagnosticEvent
    {
        return DeviceDiagnosticEvent::create(
            self::DEVICE_ID,
            'CONNECTION_LOST',
            DiagnosticSeverity::ERROR,
            'Device connection was lost.',
            new \DateTimeImmutable('2026-12-18 10:00:00 UTC'),
            new \DateTimeImmutable('2026-12-18 10:00:05 UTC'),
        );
    }
}
