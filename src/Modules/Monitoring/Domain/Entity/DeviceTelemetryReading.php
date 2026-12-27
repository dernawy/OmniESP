<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Domain\Entity;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'device_telemetry_readings')]
#[ORM\Index(
    name: 'idx_device_telemetry_device_measured',
    columns: ['device_id', 'measured_at', 'received_at'],
)]
#[ORM\Index(
    name: 'idx_device_telemetry_metric_measured',
    columns: ['metric_name', 'measured_at', 'received_at'],
)]
final class DeviceTelemetryReading
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'device_id', type: 'guid')]
    private string $deviceId;

    #[ORM\Column(name: 'metric_name', type: 'string', length: 100)]
    private string $metricName;

    #[ORM\Column(name: 'metric_value', type: 'float')]
    private float $value;

    #[ORM\Column(name: 'unit', type: 'string', length: 32, nullable: true)]
    private ?string $unit;

    #[ORM\Column(name: 'measured_at', type: 'datetime_immutable')]
    private DateTimeImmutable $measuredAt;

    #[ORM\Column(name: 'received_at', type: 'datetime_immutable')]
    private DateTimeImmutable $receivedAt;

    private function __construct(
        string $deviceId,
        string $metricName,
        float $value,
        ?string $unit,
        DateTimeImmutable $measuredAt,
        DateTimeImmutable $receivedAt,
    ) {
        $this->assertValidUuid($deviceId, 'Device ID');
        $this->assertValidMetricName($metricName);
        $this->assertValidValue($value);
        $unit = $this->normalizeAndValidateUnit($unit);

        $this->id = Uuid::v7()->toRfc4122();
        $this->deviceId = $deviceId;
        $this->metricName = $metricName;
        $this->value = $value;
        $this->unit = $unit;
        $this->measuredAt = $measuredAt;
        $this->receivedAt = $receivedAt;
    }

    public static function create(
        string $deviceId,
        string $metricName,
        float $value,
        ?string $unit,
        DateTimeImmutable $measuredAt,
        ?DateTimeImmutable $receivedAt = null,
    ): self {
        return new self(
            $deviceId,
            $metricName,
            $value,
            $unit,
            $measuredAt,
            $receivedAt ?? new DateTimeImmutable(),
        );
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getDeviceId(): string
    {
        return $this->deviceId;
    }

    public function getMetricName(): string
    {
        return $this->metricName;
    }

    public function getValue(): float
    {
        return $this->value;
    }

    public function getUnit(): ?string
    {
        return $this->unit;
    }

    public function getMeasuredAt(): DateTimeImmutable
    {
        return $this->measuredAt;
    }

    public function getReceivedAt(): DateTimeImmutable
    {
        return $this->receivedAt;
    }

    private function assertValidUuid(string $value, string $field): void
    {
        if (!Uuid::isValid($value)) {
            throw new DomainException(
                sprintf('%s must be a valid UUID.', $field)
            );
        }
    }

    private function assertValidMetricName(string $metricName): void
    {
        if (!preg_match('/^[a-z][a-z0-9_.-]{0,99}$/D', $metricName)) {
            throw new InvalidArgumentException(
                'Metric name has an invalid format.'
            );
        }
    }

    private function assertValidValue(float $value): void
    {
        if (!is_finite($value)) {
            throw new InvalidArgumentException(
                'Telemetry value must be a finite number.'
            );
        }
    }

    private function normalizeAndValidateUnit(?string $unit): ?string
    {
        if ($unit === null) {
            return null;
        }

        $unit = trim($unit);

        if (
            $unit === ''
            || mb_strlen($unit) > 32
            || preg_match('/[\x00-\x1F\x7F]/', $unit)
        ) {
            throw new InvalidArgumentException(
                'Telemetry unit is invalid.'
            );
        }

        return $unit;
    }
}
