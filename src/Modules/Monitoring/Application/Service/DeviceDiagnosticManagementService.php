<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Application\Service;

use App\Modules\Monitoring\Domain\Entity\DeviceDiagnosticEvent;
use App\Modules\Monitoring\Domain\Enum\DiagnosticSeverity;
use App\Modules\Monitoring\Domain\Repository\DeviceDiagnosticEventRepositoryInterface;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

final readonly class DeviceDiagnosticManagementService
{
    public function __construct(
        private DeviceDiagnosticEventRepositoryInterface $eventRepository,
    ) {
    }

    public function recordEvent(
        string $deviceId,
        string $eventCode,
        DiagnosticSeverity $severity,
        string $message,
        ?DateTimeImmutable $occurredAt = null,
        ?DateTimeImmutable $receivedAt = null,
    ): DeviceDiagnosticEvent {
        $this->assertValidDeviceId($deviceId);

        $receivedAt ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $occurredAt ??= $receivedAt;

        if ($occurredAt > $receivedAt->modify('+300 seconds')) {
            throw new InvalidArgumentException(
                'Diagnostic event timestamp cannot be too far in the future.'
            );
        }

        $event = DeviceDiagnosticEvent::create(
            $deviceId,
            $eventCode,
            $severity,
            $message,
            $occurredAt,
            $receivedAt,
        );

        $this->eventRepository->save($event);

        return $event;
    }

    public function getEvent(string $eventId): ?DeviceDiagnosticEvent
    {
        $this->assertValidUuid($eventId, 'Event ID');

        return $this->eventRepository->findById($eventId);
    }

    public function getDeviceEvents(
        string $deviceId,
        int $limit = 100,
    ): array {
        $this->assertValidDeviceId($deviceId);
        $this->assertValidLimit($limit);

        return $this->eventRepository->findByDeviceId($deviceId, $limit);
    }

    public function getUnresolvedEvents(
        string $deviceId,
        int $limit = 100,
    ): array {
        $this->assertValidDeviceId($deviceId);
        $this->assertValidLimit($limit);

        return $this->eventRepository->findUnresolvedByDeviceId(
            $deviceId,
            $limit,
        );
    }

    public function resolveEvent(
        string $eventId,
        ?DateTimeImmutable $resolvedAt = null,
    ): DeviceDiagnosticEvent {
        $this->assertValidUuid($eventId, 'Event ID');

        $event = $this->eventRepository->findById($eventId);

        if ($event === null) {
            throw new DomainException(
                sprintf('Diagnostic event "%s" was not found.', $eventId)
            );
        }

        $event->resolve($resolvedAt);

        $this->eventRepository->save($event);

        return $event;
    }

    public function getEventsBySeverity(
        DiagnosticSeverity $severity,
        int $limit = 100,
    ): array {
        $this->assertValidLimit($limit);

        return $this->eventRepository->findBySeverity($severity, $limit);
    }

    private function assertValidDeviceId(string $deviceId): void
    {
        $this->assertValidUuid($deviceId, 'Device ID');
    }

    private function assertValidUuid(string $value, string $field): void
    {
        if (!Uuid::isValid($value)) {
            throw new InvalidArgumentException(
                sprintf('%s must be a valid UUID.', $field)
            );
        }
    }

    private function assertValidLimit(int $limit): void
    {
        if ($limit < 1 || $limit > 500) {
            throw new InvalidArgumentException(
                'Limit must be between 1 and 500.'
            );
        }
    }
}
