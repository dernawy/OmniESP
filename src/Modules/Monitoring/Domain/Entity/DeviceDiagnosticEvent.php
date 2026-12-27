<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Domain\Entity;

use App\Modules\Monitoring\Domain\Enum\DiagnosticSeverity;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'device_diagnostic_events')]
#[ORM\Index(
    name: 'idx_device_diagnostic_device_occurred',
    columns: ['device_id', 'occurred_at', 'received_at'],
)]
#[ORM\Index(
    name: 'idx_device_diagnostic_severity',
    columns: ['severity'],
)]
#[ORM\Index(
    name: 'idx_device_diagnostic_resolved',
    columns: ['resolved_at'],
)]
final class DeviceDiagnosticEvent
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'device_id', type: 'guid')]
    private string $deviceId;

    #[ORM\Column(name: 'event_code', type: 'string', length: 100)]
    private string $eventCode;

    #[ORM\Column(
        name: 'severity',
        type: 'string',
        length: 20,
        enumType: DiagnosticSeverity::class,
    )]
    private DiagnosticSeverity $severity;

    #[ORM\Column(name: 'message', type: 'text')]
    private string $message;

    #[ORM\Column(name: 'occurred_at', type: 'datetime_immutable')]
    private DateTimeImmutable $occurredAt;

    #[ORM\Column(name: 'received_at', type: 'datetime_immutable')]
    private DateTimeImmutable $receivedAt;

    #[ORM\Column(name: 'resolved_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $resolvedAt = null;

    private function __construct(
        string $deviceId,
        string $eventCode,
        DiagnosticSeverity $severity,
        string $message,
        DateTimeImmutable $occurredAt,
        DateTimeImmutable $receivedAt,
    ) {
        $this->assertValidUuid($deviceId, 'Device ID');
        $this->assertValidEventCode($eventCode);
        $this->assertValidMessage($message);

        $this->id = Uuid::v7()->toRfc4122();
        $this->deviceId = $deviceId;
        $this->eventCode = $eventCode;
        $this->severity = $severity;
        $this->message = trim($message);
        $this->occurredAt = $occurredAt;
        $this->receivedAt = $receivedAt;
    }

    public static function create(
        string $deviceId,
        string $eventCode,
        DiagnosticSeverity $severity,
        string $message,
        DateTimeImmutable $occurredAt,
        ?DateTimeImmutable $receivedAt = null,
    ): self {
        return new self(
            $deviceId,
            $eventCode,
            $severity,
            $message,
            $occurredAt,
            $receivedAt ?? $occurredAt,
        );
    }

    /**
     * @throws \Exception
     */
    public function resolve(?DateTimeImmutable $resolvedAt = null): void
    {
        if ($this->resolvedAt !== null) {
            throw new DomainException(
                'Diagnostic event has already been resolved.'
            );
        }

        $resolvedAt ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));

        if ($resolvedAt < $this->occurredAt) {
            throw new DomainException(
                'Diagnostic event cannot be resolved before it occurred.'
            );
        }

        $this->resolvedAt = $resolvedAt;
    }

    public function isResolved(): bool
    {
        return $this->resolvedAt !== null;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getDeviceId(): string
    {
        return $this->deviceId;
    }

    public function getEventCode(): string
    {
        return $this->eventCode;
    }

    public function getSeverity(): DiagnosticSeverity
    {
        return $this->severity;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getOccurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getReceivedAt(): DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function getResolvedAt(): ?DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    private function assertValidUuid(string $value, string $field): void
    {
        if (!Uuid::isValid($value)) {
            throw new DomainException(
                sprintf('%s must be a valid UUID.', $field)
            );
        }
    }

    private function assertValidEventCode(string $eventCode): void
    {
        if (!preg_match('/^[A-Z][A-Z0-9_.-]{1,99}$/D', $eventCode)) {
            throw new InvalidArgumentException(
                'Diagnostic event code has an invalid format.'
            );
        }
    }

    private function assertValidMessage(string $message): void
    {
        $message = trim($message);

        if ($message === '') {
            throw new InvalidArgumentException(
                'Diagnostic event message cannot be empty.'
            );
        }

        if (mb_strlen($message) > 5000) {
            throw new InvalidArgumentException(
                'Diagnostic event message cannot exceed 5000 characters.'
            );
        }
    }
}
