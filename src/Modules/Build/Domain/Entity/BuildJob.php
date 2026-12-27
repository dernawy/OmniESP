<?php

declare(strict_types=1);

namespace App\Modules\Build\Domain\Entity;

use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\ValueObject\BuildResult;
use App\Modules\Build\Domain\ValueObject\BuildTarget;
use DateTimeImmutable;
use DomainException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'build_jobs')]
#[ORM\Index(name: 'idx_build_job_status_created', columns: ['status', 'created_at'])]
#[ORM\Index(name: 'idx_build_job_firmware', columns: ['firmware_id'])]
#[ORM\Index(name: 'idx_build_job_project', columns: ['project_id'])]
#[ORM\Index(name: 'idx_build_job_submitter_status', columns: ['submitted_by_user_id', 'status'])]
class BuildJob
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\Column(name: 'firmware_id', type: 'guid')]
    private string $firmwareId;

    #[ORM\Column(name: 'configuration_revision_id', type: 'guid', nullable: true)]
    private ?string $configurationRevisionId;

    #[ORM\Column(name: 'generation_attempt_id', type: 'guid', nullable: true)]
    private ?string $generationAttemptId;

    #[ORM\Column(name: 'generation_snapshot_checksum', length: 64, nullable: true)]
    private ?string $generationSnapshotChecksum;

    #[ORM\Column(name: 'project_id', type: 'guid')]
    private string $projectId;

    #[ORM\Column(name: 'submitted_by_user_id', type: 'guid', nullable: true)]
    private ?string $submittedByUserId;

    #[ORM\Column(name: 'platform_code', length: 100)]
    private string $platformCode;

    #[ORM\Column(length: 100)]
    private string $environment;

    #[ORM\Column(enumType: BuildStatus::class)]
    private BuildStatus $status;

    #[ORM\Column(name: 'attempt_count', type: 'integer')]
    private int $attemptCount = 0;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'started_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $startedAt = null;

    #[ORM\Column(name: 'finished_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    #[ORM\Column(name: 'result_data', type: 'json', nullable: true)]
    private ?array $resultData = null;

    #[ORM\Column(name: 'failure_message', type: 'text', nullable: true)]
    private ?string $failureMessage = null;

    #[ORM\Column(type: 'smallint', options: ['default' => 0])]
    private int $progress = 0;

    #[ORM\Column(length: 120, options: ['default' => 'Queued'])]
    private string $stage = 'Queued';

    #[ORM\Column(name: 'monitor_output', type: 'text')]
    private string $monitorOutput = '';

    #[ORM\Column(name: 'lock_version', type: 'integer', options: ['default' => 1])]
    #[ORM\Version]
    private int $lockVersion = 1;

    private function __construct(string $id, string $firmwareId, string $projectId, ?string $submittedByUserId, BuildTarget $target, DateTimeImmutable $createdAt, ?string $configurationRevisionId = null, ?string $generationAttemptId = null, ?string $generationSnapshotChecksum = null,) {

        $this->assertIdentifier($id, 'Build job ID');
        $this->assertIdentifier($firmwareId, 'Firmware ID');
        $this->assertIdentifier($projectId, 'Project ID');

        $hasRevision = $configurationRevisionId !== null;
        $hasAttempt = $generationAttemptId !== null;
        $hasChecksum = $generationSnapshotChecksum !== null;

        if ($hasRevision !== $hasAttempt || $hasRevision !== $hasChecksum) {
            throw new DomainException('Build job generation binding must provide the revision, attempt, and snapshot checksum together.');
        }

        if ($hasRevision) {
            $this->assertIdentifier($configurationRevisionId, 'Configuration revision ID');
            $this->assertIdentifier($generationAttemptId, 'Generation attempt ID');

            if (!preg_match('/^[a-f0-9]{64}$/iD', $generationSnapshotChecksum)) {
                throw new DomainException('Build job generation snapshot checksum must be a valid SHA-256 checksum.');
            }
        }

        $this->id = $id;
        $this->firmwareId = $firmwareId;
        $this->projectId = $projectId;
        $this->submittedByUserId = $submittedByUserId;
        $this->configurationRevisionId = $configurationRevisionId;
        $this->generationAttemptId = $generationAttemptId;
        $this->generationSnapshotChecksum = $generationSnapshotChecksum;
        $this->platformCode = $target->platformCode;
        $this->environment = $target->environment;
        $this->status = BuildStatus::QUEUED;
        $this->createdAt = $createdAt;
    }

    public static function create(string $firmwareId, string $projectId, BuildTarget $target, ?string $submittedByUserId = null, ?string $configurationRevisionId = null, ?string $generationAttemptId = null, ?string $generationSnapshotChecksum = null,): self {

        return new self(
            id: Uuid::v7()->toRfc4122(),
            firmwareId: $firmwareId,
            projectId: $projectId,
            submittedByUserId: $submittedByUserId,
            target: $target,
            createdAt: new DateTimeImmutable(),
            configurationRevisionId: $configurationRevisionId,
            generationAttemptId: $generationAttemptId,
            generationSnapshotChecksum: $generationSnapshotChecksum,
        );
    }

    public function start(): void
    {
        if (!$this->status->canStart()) {
            throw new DomainException('Only queued build jobs can be started.');
        }

        $this->status = BuildStatus::RUNNING;
        $this->startedAt = new DateTimeImmutable();
        $this->finishedAt = null;
        $this->failureMessage = null;
        $this->resultData = null;
        $this->progress = 1;
        $this->stage = 'Preparing build environment';
        $this->monitorOutput = '';
        ++$this->attemptCount;
    }

    public function succeed(BuildResult $result): void
    {
        $this->assertRunning();

        if (!$result->successful) {
            throw new DomainException('A failed build result cannot complete a job successfully.');
        }

        $this->resultData = $result->toArray();
        $this->status = BuildStatus::SUCCEEDED;
        $this->finishedAt = new DateTimeImmutable();
        $this->failureMessage = null;
        $this->progress = 100;
        $this->stage = 'Build completed';
    }

    public function fail(BuildResult $result, ?string $failureMessage = null,): void {

        $this->assertRunning();

        if ($result->successful) {
            throw new DomainException('A successful build result cannot fail a job.');
        }

        $this->resultData = $result->toArray();
        $this->status = BuildStatus::FAILED;
        $this->finishedAt = new DateTimeImmutable();

        $failureMessage = $failureMessage !== null ? trim($failureMessage) : null;

        $this->failureMessage = $failureMessage === '' ? null : $failureMessage;
        $this->stage = 'Build failed';
    }

    public function cancel(): void
    {
        if (!$this->status->canCancel()) {
            throw new DomainException('This build job cannot be cancelled in its current state.');
        }

        $this->status = BuildStatus::CANCELLED;
        $this->finishedAt = new DateTimeImmutable();
    }

    public function retry(): void
    {
        if (!$this->status->canRetry()) {
            throw new DomainException('Only failed or cancelled build jobs can be retried.');
        }

        $this->status = BuildStatus::QUEUED;
        $this->startedAt = null;
        $this->finishedAt = null;
        $this->resultData = null;
        $this->failureMessage = null;
        $this->progress = 0;
        $this->stage = 'Queued';
        $this->monitorOutput = '';
    }

    public function reportProgress(int $progress, string $stage, string $output = ''): void
    {
        $this->assertRunning();
        $progress = max($this->progress, min(99, max(1, $progress)));
        $stage = trim($stage);
        if ($stage !== '') {
            $this->stage = mb_substr($stage, 0, 120, 'UTF-8');
        }
        $output = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $output) ?? '';
        if ($output !== '') {
            $this->monitorOutput = mb_substr($this->monitorOutput . $output, -24000, null, 'UTF-8');
        }
        $this->progress = $progress;
    }

    private function assertRunning(): void
    {
        if (!$this->status->canComplete()) {
            throw new DomainException('Only running build jobs can be completed.');
        }
    }

    private function assertIdentifier(string $value, string $label): void
    {
        if (trim($value) === '') {
            throw new DomainException(sprintf('%s cannot be empty.', $label));
        }
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getFirmwareId(): string
    {
        return $this->firmwareId;
    }

    public function getConfigurationRevisionId(): ?string
    {
        return $this->configurationRevisionId;
    }

    public function getGenerationAttemptId(): ?string
    {
        return $this->generationAttemptId;
    }

    public function getGenerationSnapshotChecksum(): ?string
    {
        return $this->generationSnapshotChecksum;
    }

    public function getProjectId(): string
    {
        return $this->projectId;
    }

    public function getSubmittedByUserId(): ?string
    {
        return $this->submittedByUserId;
    }

    public function getProgress(): int
    {
        return $this->progress;
    }

    public function getStage(): string
    {
        return $this->stage;
    }

    public function getMonitorOutput(): string
    {
        return $this->monitorOutput;
    }

    public function getTarget(): BuildTarget
    {
        return new BuildTarget(platformCode: $this->platformCode, environment: $this->environment,);
    }

    public function getStatus(): BuildStatus
    {
        return $this->status;
    }

    public function getAttemptCount(): int
    {
        return $this->attemptCount;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStartedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getResult(): ?BuildResult
    {
        return $this->resultData !== null ? BuildResult::fromArray($this->resultData) : null;
    }

    public function getFailureMessage(): ?string
    {
        return $this->failureMessage;
    }

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }
}
