<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\Entity;

use App\Modules\Firmware\Domain\Enum\FirmwareGenerationAttemptStatus;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use DomainException;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'firmware_generation_attempts')]
#[ORM\Index(name: 'idx_firmware_generation_attempt_firmware', columns: ['firmware_id', 'created_at'])]
#[ORM\Index(name: 'idx_firmware_generation_attempt_status_lease', columns: ['status', 'lease_expires_at'])]
final class FirmwareGenerationAttempt
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'firmware_id', type: 'guid')]
    private string $firmwareId;

    #[ORM\Column(name: 'configuration_revision_id', type: 'guid')]
    private string $configurationRevisionId;

    #[ORM\Column(type: 'json')]
    private array $snapshot;

    #[ORM\Column(name: 'snapshot_checksum', length: 64)]
    private string $snapshotChecksum;

    #[ORM\Column(length: 20, enumType: FirmwareGenerationAttemptStatus::class)]
    private FirmwareGenerationAttemptStatus $status;

    /**
     * @var list<array{path: string, checksum: string, size: int}>
     */
    #[ORM\Column(name: 'source_files', type: 'json')]
    private array $sourceFiles = [];

    #[ORM\Column(name: 'manifest_checksum', length: 64, nullable: true)]
    private ?string $manifestChecksum = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'started_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $startedAt = null;

    #[ORM\Column(name: 'heartbeat_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $heartbeatAt = null;

    #[ORM\Column(name: 'lease_expires_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $leaseExpiresAt = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $progress = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $message = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $error = null;

    #[ORM\Column(name: 'finished_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    private function __construct(
        string $firmwareId,
        string $configurationRevisionId,
        FirmwareGenerationSnapshot $snapshot,
        FirmwareGenerationAttemptId $attemptId,
    ) {
        if (!Uuid::isValid($firmwareId) || !Uuid::isValid($configurationRevisionId)) {
            throw new InvalidArgumentException('Generation attempt requires valid firmware and configuration revision UUIDs.');
        }

        $this->id = $attemptId->getValue();
        $this->firmwareId = strtolower($firmwareId);
        $this->configurationRevisionId = strtolower($configurationRevisionId);
        $this->snapshot = $snapshot->toArray();
        $this->snapshotChecksum = $snapshot->getChecksum();
        $this->status = FirmwareGenerationAttemptStatus::QUEUED;
        $this->createdAt = new DateTimeImmutable();
        $this->message = 'Waiting for a generation worker.';
    }

    public static function create(
        string $firmwareId,
        string $configurationRevisionId,
        FirmwareGenerationSnapshot $snapshot,
        FirmwareGenerationAttemptId $attemptId,
    ): self {
        return new self($firmwareId, $configurationRevisionId, $snapshot, $attemptId);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getFirmwareId(): string
    {
        return $this->firmwareId;
    }

    public function getConfigurationRevisionId(): string
    {
        return $this->configurationRevisionId;
    }

    public function getStatus(): FirmwareGenerationAttemptStatus
    {
        return $this->status;
    }

    public function getSnapshotChecksum(): string
    {
        return $this->snapshotChecksum;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStartedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getHeartbeatAt(): ?DateTimeImmutable
    {
        return $this->heartbeatAt;
    }

    public function getLeaseExpiresAt(): ?DateTimeImmutable
    {
        return $this->leaseExpiresAt;
    }

    public function getProgress(): ?int
    {
        return $this->progress;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getManifestChecksum(): ?string
    {
        return $this->manifestChecksum;
    }

    public function getSnapshot(): FirmwareGenerationSnapshot
    {
        $snapshot = new FirmwareGenerationSnapshot($this->snapshot);

        if (!hash_equals($this->snapshotChecksum, $snapshot->getChecksum())) {
            throw new DomainException('Firmware generation attempt snapshot failed its integrity check.');
        }

        return $snapshot;
    }

    /**
     * @return list<FirmwareSourceFileMetadata>
     */
    public function getSourceFiles(): array
    {
        if ($this->status === FirmwareGenerationAttemptStatus::GENERATED) {
            $manifest = json_encode($this->sourceFiles, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($this->manifestChecksum === null || !hash_equals($this->manifestChecksum, hash('sha256', $manifest))) {
                throw new DomainException('Firmware generation attempt source manifest failed its integrity check.');
            }
        }

        return array_map(
            static fn (array $file): FirmwareSourceFileMetadata => new FirmwareSourceFileMetadata($file['path'], $file['checksum'], $file['size']),
            $this->sourceFiles,
        );
    }

    public function start(int $leaseSeconds = 120): void
    {
        if ($this->status !== FirmwareGenerationAttemptStatus::QUEUED || $leaseSeconds < 30 || $leaseSeconds > 3600) {
            throw new DomainException('Generation attempt cannot be started with the supplied state or lease duration.');
        }

        $now = new DateTimeImmutable();

        $this->status = FirmwareGenerationAttemptStatus::GENERATING;
        $this->startedAt = $now;
        $this->heartbeatAt = $now;
        $this->leaseExpiresAt = $now->modify(sprintf('+%d seconds', $leaseSeconds));
        $this->message = 'Generation worker is preparing source generation.';
        $this->error = null;
    }

    public function heartbeat(int $leaseSeconds = 120, ?int $progress = null, ?string $message = null): void
    {
        if (
            $this->status !== FirmwareGenerationAttemptStatus::GENERATING
            || $leaseSeconds < 30
            || $leaseSeconds > 3600
            || ($progress !== null && ($progress < 0 || $progress > 99))
        ) {
            throw new DomainException('Generation attempt heartbeat is invalid for its current state.');
        }

        if ($message !== null) {
            $message = trim($message);

            if ($message === '' || mb_strlen($message) > 255) {
                throw new InvalidArgumentException('Generation attempt message must contain between 1 and 255 characters.');
            }

            $this->message = $message;
        }

        $this->progress = $progress;
        $this->heartbeatAt = new DateTimeImmutable();
        $this->leaseExpiresAt = $this->heartbeatAt->modify(sprintf('+%d seconds', $leaseSeconds));
    }

    /**
     * @param iterable<FirmwareSourceFileMetadata> $files
     */
    public function complete(iterable $files): void
    {
        if ($this->status !== FirmwareGenerationAttemptStatus::GENERATING) {
            throw new DomainException('Only a running generation attempt can complete.');
        }

        $indexed = [];

        foreach ($files as $file) {
            if (!$file instanceof FirmwareSourceFileMetadata) {
                throw new InvalidArgumentException('Generation attempt files must be source-file metadata.');
            }

            $path = $file->getPath();

            if (isset($indexed[$path])) {
                throw new DomainException(sprintf('Duplicate generated source file path "%s".', $path));
            }

            $indexed[$path] = $file->toArray();
        }

        if ($indexed === []) {
            throw new DomainException('A successful generation attempt must contain source files.');
        }

        ksort($indexed, SORT_STRING);
        $this->sourceFiles = array_values($indexed);

        $manifest = json_encode($this->sourceFiles, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->manifestChecksum = hash('sha256', $manifest);
        $this->status = FirmwareGenerationAttemptStatus::GENERATED;
        $this->progress = 100;
        $this->message = 'Firmware source generation completed.';
        $this->error = null;
        $this->finishedAt = new DateTimeImmutable();
        $this->heartbeatAt = null;
        $this->leaseExpiresAt = null;
    }

    public function fail(string $message): void
    {
        if (!in_array($this->status, [FirmwareGenerationAttemptStatus::QUEUED, FirmwareGenerationAttemptStatus::GENERATING], true)) {
            throw new DomainException('Only an active generation attempt can fail.');
        }

        $this->status = FirmwareGenerationAttemptStatus::FAILED;
        $this->sourceFiles = [];
        $this->manifestChecksum = null;
        $this->progress = null;
        $this->message = 'Firmware generation failed.';
        $this->error = trim($message);
        $this->finishedAt = new DateTimeImmutable();
        $this->heartbeatAt = null;
        $this->leaseExpiresAt = null;
    }

    public function hasExpiredLease(?DateTimeImmutable $now = null): bool
    {
        return $this->status === FirmwareGenerationAttemptStatus::GENERATING
            && $this->leaseExpiresAt !== null
            && $this->leaseExpiresAt <= ($now ?? new DateTimeImmutable());
    }
}
