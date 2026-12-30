<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\Entity;

use App\Modules\Firmware\Domain\Enum\FirmwareStatus;
use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationLease;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFileMetadata;
use App\Modules\Firmware\Domain\ValueObject\FirmwareVersion;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationAttemptId;


/**
 * Represents a firmware version generated for one project device.
 *
 * Source contents are stored by the infrastructure artifact-storage
 * implementation. This aggregate stores only file metadata and checksums.
 */
#[ORM\Entity]
#[ORM\Table(name: 'firmwares')]
#[ORM\Index(name: 'idx_firmware_project', columns: ['project_id'])]
#[ORM\Index(name: 'idx_firmware_device', columns: ['device_id'])]
#[ORM\Index(name: 'idx_firmware_status', columns: ['status'])]
#[ORM\Index(name: 'idx_firmware_generation_recovery', columns: ['status', 'generation_lease_expires_at'])]
#[ORM\Index(name: 'idx_firmware_project_device_version', columns: ['project_id', 'device_id', 'version'])]
#[ORM\Index(name: 'idx_firmware_current_configuration_revision', columns: ['current_configuration_revision_id'])]
final class Firmware
{
    private const MAX_NAME_LENGTH = 120;

    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'project_id', type: 'guid')]
    private string $projectId;

    #[ORM\Column(name: 'device_id', type: 'guid')]
    private string $deviceId;

    #[ORM\Column(length: self::MAX_NAME_LENGTH)]
    private string $name;

    #[ORM\Column(length: 64)]
    private string $version;

    #[ORM\Column(length: 20, enumType: FirmwareStatus::class)]
    private FirmwareStatus $status;

    /**
     * @var list<array{path: string, checksum: string, size: int}>
     */
    #[ORM\Column(name: 'source_files', type: 'json')]
    private array $sourceFiles = [];

    #[ORM\Column(name: 'manifest_checksum', length: 64, nullable: true)]
    private ?string $manifestChecksum = null;

    #[ORM\Column(name: 'generation_configuration', type: 'json', nullable: true)]
    private ?array $generationConfiguration = null;

    /**
     * Identifier of the currently selected immutable configuration revision.
     */
    #[ORM\Column(name: 'current_configuration_revision_id', type: 'guid', nullable: true)]
    private ?string $currentConfigurationRevisionId = null;

    #[ORM\Column(name: 'generation_snapshot', type: 'json', nullable: true)]
    private ?array $generationSnapshot = null;

    #[ORM\Column(name: 'generation_snapshot_checksum', length: 64, nullable: true)]
    private ?string $generationSnapshotChecksum = null;

    /**
     * Identifier of the currently active generation attempt.
     */
    #[ORM\Column(length: 36, nullable: true)]
    private ?string $generationAttemptId = null;

    /**
     * Time at which the current generation attempt started.
     */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $generationStartedAt = null;

    /**
     * Last successful heartbeat from the active generation worker.
     */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $generationHeartbeatAt = null;

    /**
     * Expiration time of the active generation worker lease.
     */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $generationLeaseExpiresAt = null;
    #[ORM\Column(name: 'generation_progress', type: 'smallint', nullable: true)]
    private ?int $generationProgress = null;

    #[ORM\Column(name: 'generation_message', length: 255, nullable: true)]
    private ?string $generationMessage = null;

    #[ORM\Column(name: 'generation_error', type: 'text', nullable: true)]
    private ?string $generationError = null;

    /**
     * Optimistic locking prevents an old worker from overwriting a newer
     * generation attempt when both processes update the same firmware.
     */
    /**
     * Doctrine optimistic-lock counter.
     *
     * This is separate from the firmware's semantic version.
     */
    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: 'integer')]
    private int $lockVersion = 1;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'generated_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $generatedAt = null;

    #[ORM\Column(name: 'deleted_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    #[ORM\Column(name: 'deletion_cleanup_completed', type: 'boolean', nullable: true)]
    private ?bool $deletionCleanupCompleted = null;

    private function __construct(string $projectId, string $deviceId, string $name, FirmwareVersion $version) {
        $projectId = strtolower(trim($projectId));
        $deviceId = strtolower(trim($deviceId));

        if (!Uuid::isValid($projectId) || !Uuid::isValid($deviceId)) {
            throw new \InvalidArgumentException('Project and device identifiers must be valid UUIDs.');
        }

        $this->id = Uuid::v7()->toRfc4122();
        $this->projectId = $projectId;
        $this->deviceId = $deviceId;
        $this->name = self::validateName($name);
        $this->version = $version->getValue();
        $this->status = FirmwareStatus::DRAFT;

        $now = new \DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public static function create(string $projectId, string $deviceId, string $name, FirmwareVersion $version): self {
        return new self($projectId, $deviceId, $name, $version);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getProjectId(): string
    {
        return $this->projectId;
    }

    public function getDeviceId(): string
    {
        return $this->deviceId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getVersion(): FirmwareVersion
    {
        return new FirmwareVersion($this->version);
    }

    public function getStatus(): FirmwareStatus
    {
        return $this->status;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function markDeleted(): void
    {
        if ($this->status === FirmwareStatus::QUEUED || $this->status === FirmwareStatus::GENERATING) {
            throw new \DomainException('Firmware cannot be deleted while source generation is active.');
        }

        if ($this->deletedAt === null) {
            $this->deletedAt = new \DateTimeImmutable();
            $this->deletionCleanupCompleted = false;
            $this->touch();
        }
    }

    public function isDeletionCleanupPending(): bool
    {
        return $this->deletedAt !== null && $this->deletionCleanupCompleted === false;
    }

    public function isDeletionCleanupCompleted(): bool
    {
        return $this->deletedAt !== null && $this->deletionCleanupCompleted === true;
    }

    public function markDeletionCleanupCompleted(): void
    {
        if ($this->deletedAt === null) {
            throw new \DomainException('Deletion cleanup cannot be completed before firmware deletion.');
        }

        if ($this->deletionCleanupCompleted === true) {
            return;
        }

        if ($this->deletionCleanupCompleted !== false) {
            throw new \DomainException('This firmware has no pending deletion-cleanup record.');
        }

        $this->deletionCleanupCompleted = true;
        $this->touch();
    }

    /**
     * Returns the active generation attempt identifier.
     */
    public function getGenerationAttemptId(): ?FirmwareGenerationAttemptId
    {
        return $this->generationAttemptId !== null ? new FirmwareGenerationAttemptId($this->generationAttemptId) : null;
    }

    /**
     * Returns the start time of the current generation attempt.
     */
    public function getGenerationStartedAt(): ?\DateTimeImmutable
    {
        return $this->generationStartedAt;
    }

    /**
     * Returns the last heartbeat time of the active generation attempt.
     */
    public function getGenerationHeartbeatAt(): ?\DateTimeImmutable
    {
        return $this->generationHeartbeatAt;
    }

    /**
     * Returns the expiration time of the active generation lease.
     */
    public function getGenerationLeaseExpiresAt(): ?DateTimeImmutable
    {
        return $this->generationLeaseExpiresAt;
    }

    /**
     * Returns the current generation lease, if one is active.
     */
    public function getGenerationProgress(): ?int
    {
        return $this->generationProgress;
    }

    public function getGenerationMessage(): ?string
    {
        return $this->generationMessage;
    }

    public function getGenerationError(): ?string
    {
        return $this->generationError;
    }
    public function getGenerationLease(): ?FirmwareGenerationLease
    {
        if ($this->generationAttemptId === null || $this->generationLeaseExpiresAt === null) {
            return null;
        }

        return new FirmwareGenerationLease(new FirmwareGenerationAttemptId($this->generationAttemptId), $this->generationLeaseExpiresAt);
    }

    /**
     * Returns the Doctrine optimistic-lock counter.
     */
    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }

    /**
     * @return list<FirmwareSourceFileMetadata>
     */
    public function getSourceFiles(): array
    {
        return array_map(static fn (array $file): FirmwareSourceFileMetadata => new FirmwareSourceFileMetadata($file['path'], $file['checksum'], $file['size']), $this->sourceFiles);
    }

    public function getManifestChecksum(): ?string
    {
        return $this->manifestChecksum;
    }

    /**
     * Returns the identifier of the currently selected configuration revision.
     */
    public function getCurrentConfigurationRevisionId(): ?string
    {
        return $this->currentConfigurationRevisionId;
    }

    public function getGenerationConfiguration(): ?FirmwareGenerationConfiguration
    {
        if ($this->generationConfiguration === null) {
            return null;
        }

        $configuration = $this->generationConfiguration;

        return new FirmwareGenerationConfiguration(FirmwareTargetType::from($configuration['target_type']), $configuration['platform_code'], $configuration['target_code'], $configuration['toolchain_code'], $configuration['framework_code'], $configuration['options'] ?? []);
    }

    public function getGenerationSnapshot(): ?FirmwareGenerationSnapshot
    {
        return $this->generationSnapshot === null ? null : new FirmwareGenerationSnapshot($this->generationSnapshot);
    }

    public function getGenerationSnapshotChecksum(): ?string
    {
        return $this->generationSnapshotChecksum;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getGeneratedAt(): ?\DateTimeImmutable
    {
        return $this->generatedAt;
    }

    /**
     * Renews the lease for the current generation worker.
     *
     * The attempt identifier prevents an outdated worker from renewing
     * a newer attempt's lease.
     *
     * @throws \InvalidArgumentException When the lease duration is invalid.
     * @throws \DomainException When the attempt is no longer active.
     * @throws \DateMalformedStringException
     */
    public function renewGenerationLease(FirmwareGenerationAttemptId $attemptId, int $durationSeconds = 120, ?\DateTimeImmutable $now = null): void {
        $this->assertCurrentGenerationAttempt($attemptId);

        if ($this->status !== FirmwareStatus::GENERATING) {
            throw new \DomainException('A generation lease can only be renewed while generation is running.');
        }

        if ($durationSeconds < 30 || $durationSeconds > 3600) {
            throw new \InvalidArgumentException('A generation lease must last between 30 and 3600 seconds.');
        }

        $now ??= new \DateTimeImmutable();

        $this->generationHeartbeatAt = $now;
        $this->generationLeaseExpiresAt = $now->modify(sprintf('+%d seconds', $durationSeconds));

        $this->touch();
    }

    /**
     * Determines whether the current generation lease has expired.
     */
    public function hasExpiredGenerationLease(?\DateTimeImmutable $now = null): bool {
        if ($this->status !== FirmwareStatus::GENERATING || $this->generationLeaseExpiresAt === null) {
            return false;
        }

        $now ??= new \DateTimeImmutable();

        return $this->generationLeaseExpiresAt <= $now;
    }

    public function rename(string $name): void
    {
        $this->assertEditable();

        $name = self::validateName($name);

        if ($this->name === $name) {
            return;
        }

        $this->name = $name;
        $this->touch();
    }

    /**
     * Applies an immutable configuration revision to this firmware.
     *
     * The revision must belong to this firmware. Applying a revision updates
     * the current configuration but does not start source generation.
     */
    public function applyConfigurationRevision(FirmwareConfigurationRevision $revision): void
    {
        $this->assertEditable();

        if ($revision->getFirmwareId() !== $this->id) {
            throw new \DomainException('A configuration revision can only be applied to its own firmware.');
        }

        if (!$revision->verifyIntegrity()) {
            throw new \DomainException('The firmware configuration revision failed its integrity check.');
        }

        $configuration = $revision->getConfiguration();

        $this->currentConfigurationRevisionId = $revision->getId();
        $this->generationConfiguration = $configuration->toArray();

        // A changed configuration invalidates any previously captured snapshot.
        $this->generationSnapshot = null;
        $this->generationSnapshotChecksum = null;

        $this->touch();
    }

    /**
     * Queues a new generation attempt for a background worker.
     *
     * Previous attempt metadata is discarded. Existing attempt artifacts must
     * be cleaned up separately by the application service.
     */
    public function queueGeneration(
        FirmwareGenerationConfiguration $configuration,
        FirmwareGenerationSnapshot $snapshot,
        FirmwareGenerationAttemptId $attemptId,
    ): void {
        if (!$this->status->canStartGeneration()) {
            throw new \DomainException(sprintf(
                'Firmware cannot be queued from status "%s".',
                $this->status->value,
            ));
        }

        if (
            $this->currentConfigurationRevisionId !== null
            && $this->generationConfiguration !== $configuration->toArray()
        ) {
            throw new \DomainException(
                'The supplied generation configuration does not match the currently selected configuration revision.',
            );
        }

        $this->generationConfiguration = $configuration->toArray();
        $this->generationSnapshot = $snapshot->toArray();
        $this->generationSnapshotChecksum = $snapshot->getChecksum();

        // Persist the attempt identity before dispatching the worker message.
        $this->generationAttemptId = $attemptId->getValue();

        $this->generationStartedAt = null;
        $this->generationHeartbeatAt = null;
        $this->generationLeaseExpiresAt = null;

        $this->sourceFiles = [];
        $this->manifestChecksum = null;
        $this->generatedAt = null;
        $this->generationProgress = null;
        $this->generationMessage = 'Waiting for a generation worker.';
        $this->generationError = null;

        $this->status = FirmwareStatus::QUEUED;

        $this->touch();
    }

    public function failQueuedGeneration(string $message): void
    {
        if ($this->status !== FirmwareStatus::QUEUED) {
            throw new \DomainException('Only a queued firmware generation can fail before worker startup.');
        }

        $this->status = FirmwareStatus::INVALID;
        $this->generationProgress = null;
        $this->generationMessage = 'Firmware generation could not be queued.';
        $this->generationError = trim($message);
        $this->touch();
    }

    public function reportGenerationProgress(FirmwareGenerationAttemptId $attemptId, ?int $progress, string $message): void
    {
        $this->assertCurrentGenerationAttempt($attemptId);

        if ($this->status !== FirmwareStatus::GENERATING) {
            throw new \DomainException('Progress can only be reported while firmware generation is running.');
        }

        if ($progress !== null && ($progress < 0 || $progress > 99)) {
            throw new \InvalidArgumentException('Generation progress must be between 0 and 99.');
        }

        $message = trim($message);
        if ($message === '' || mb_strlen($message) > 255) {
            throw new \InvalidArgumentException('Generation progress messages must contain between 1 and 255 characters.');
        }

        $this->generationProgress = $progress;
        $this->generationMessage = $message;
        $this->touch();
    }
    public function startGeneration(FirmwareGenerationConfiguration $configuration, FirmwareGenerationSnapshot $snapshot, FirmwareGenerationAttemptId $attemptId): void {
        if (!$this->status->canStartGeneration() && $this->status !== FirmwareStatus::QUEUED) {
            throw new \DomainException(sprintf('Firmware cannot start generation from status "%s".', $this->status->value));
        }

        $this->sourceFiles = [];
        $this->manifestChecksum = null;
        $this->generatedAt = null;

        $this->generationConfiguration = $configuration->toArray();
        $this->generationSnapshot = $snapshot->toArray();
        $this->generationSnapshotChecksum = $snapshot->getChecksum();

        $this->generationAttemptId = $attemptId->getValue();

        $now = new \DateTimeImmutable();

        $this->generationStartedAt = $now;
        $this->generationHeartbeatAt = $now;
        $this->generationLeaseExpiresAt = $now->modify('+120 seconds');
        $this->generationProgress = null;
        $this->generationMessage = 'Generation worker is preparing source generation.';
        $this->generationError = null;

        $this->status = FirmwareStatus::GENERATING;

        $this->touch();
    }

    /**
     * Completes generation only when the supplied attempt is still current.
     *
     * @param iterable<FirmwareSourceFileMetadata> $files
     * @throws \JsonException
     */
    public function completeGeneration(iterable $files, FirmwareGenerationAttemptId $attemptId): void {
        $this->assertCurrentGenerationAttempt($attemptId);

        if ($this->status !== FirmwareStatus::GENERATING) {
            throw new \DomainException('Firmware can only complete while generation is running.');
        }

        if ($this->generationConfiguration === null || $this->generationSnapshot === null || $this->generationSnapshotChecksum === null) {
            throw new \DomainException('Generation configuration and snapshot must exist before completion.');
        }

        $metadataByPath = [];

        foreach ($files as $file) {
            if (!$file instanceof FirmwareSourceFileMetadata) {
                throw new \InvalidArgumentException('Every generated file must be a FirmwareSourceFileMetadata instance.');
            }

            $path = $file->getPath();

            if (isset($metadataByPath[$path])) {
                throw new \DomainException(sprintf('Duplicate generated source file path "%s".', $path));
            }

            $metadataByPath[$path] = $file->toArray();
        }

        if ($metadataByPath === []) {
            throw new \DomainException('Firmware generation must produce at least one source file.');
        }

        ksort($metadataByPath, SORT_STRING);

        $canonicalManifest = json_encode(array_values($metadataByPath), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $this->sourceFiles = array_values($metadataByPath);
        $this->manifestChecksum = hash('sha256', $canonicalManifest);
        $this->generatedAt = new \DateTimeImmutable();
        $this->generationProgress = 100;
        $this->generationMessage = 'Firmware source generation completed.';
        $this->generationError = null;
        $this->status = FirmwareStatus::GENERATED;

        $this->generationHeartbeatAt = null;
        $this->generationLeaseExpiresAt = null;

        $this->touch();
    }

    /**
     * Marks the current attempt as failed.
     *
     * An outdated worker cannot fail a newer generation attempt.
     */
    public function failGeneration(FirmwareGenerationAttemptId $attemptId, string $message = "Firmware generation failed."): void {
        $this->assertCurrentGenerationAttempt($attemptId);

        if ($this->status !== FirmwareStatus::GENERATING) {
            throw new \DomainException('Only a firmware currently being generated can be marked as failed.');
        }

        $this->sourceFiles = [];
        $this->manifestChecksum = null;
        $this->generatedAt = null;

        $this->generationProgress = null;
        $this->generationMessage = 'Firmware generation failed.';
        $this->generationError = trim($message);
        $this->status = FirmwareStatus::INVALID;

        $this->generationHeartbeatAt = null;
        $this->generationLeaseExpiresAt = null;

        $this->touch();
    }

    /**
     * Reopens a generated or invalid firmware as a clean draft.
     *
     * The application service must delete stored artifacts as part of
     * the same use case; this aggregate does not access storage itself.
     */
    public function reopen(): void
    {
        if (!$this->status->canReopen()) {
            throw new \DomainException('Firmware cannot be reopened from its current status.');
        }

        $this->generationProgress = null;
        $this->generationMessage = null;
        $this->generationError = null;
        $this->generationAttemptId = null;
        $this->generationStartedAt = null;
        $this->generationConfiguration = null;
        $this->generationHeartbeatAt = null;
        $this->generationLeaseExpiresAt = null;
        $this->generationSnapshot = null;
        $this->generationSnapshotChecksum = null;
        $this->sourceFiles = [];
        $this->manifestChecksum = null;
        $this->generatedAt = null;

        $this->status = FirmwareStatus::DRAFT;
        $this->touch();
    }

    public function archive(): void
    {
        if (!$this->status->canArchive()) {
            throw new \DomainException('Firmware cannot be archived from its current status.');
        }

        $this->status = FirmwareStatus::ARCHIVED;
        $this->touch();
    }

    public function assertEditable(): void
    {
        if ($this->isDeleted()) {
            throw new \DomainException('Deleted firmware cannot be modified.');
        }
        if (!$this->status->isEditable()) {
            throw new \DomainException('Firmware cannot be modified in its current status.');
        }
    }

    /**
     * Ensures that a worker is operating on the current generation attempt.
     */
    private function assertCurrentGenerationAttempt(FirmwareGenerationAttemptId $attemptId): void {
        if ($this->generationAttemptId === null || $this->generationAttemptId !== $attemptId->getValue()) {
            throw new \DomainException('This generation worker belongs to an outdated attempt.');
        }
    }

    private static function validateName(string $name): string
    {
        $name = trim($name);

        if ($name === '' || preg_match_all('/./us', $name) === false || mb_strlen($name, 'UTF-8') > self::MAX_NAME_LENGTH) {
            throw new \InvalidArgumentException('Firmware name must contain between 1 and 120 valid UTF-8 characters.');
        }

        return $name;
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
