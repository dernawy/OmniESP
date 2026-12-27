<?php


declare(strict_types=1);

namespace App\Modules\Deployment\Domain\Entity;

use App\Modules\Deployment\Domain\Enum\DeploymentStatus;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use DomainException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'deployment_jobs')]
#[ORM\Index(name: 'idx_deployment_jobs_project', columns: ['project_id'],)]
#[ORM\Index(name: 'idx_deployment_jobs_device', columns: ['device_id'],)]
#[ORM\Index(name: 'idx_deployment_jobs_firmware', columns: ['firmware_id'],)]
#[ORM\Index(name: 'idx_deployment_jobs_build', columns: ['build_job_id'],)]
#[ORM\Index(name: 'idx_deployment_jobs_status_created', columns: ['status', 'created_at'],)]
final class DeploymentJob
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'project_id', type: 'guid')]
    private string $projectId;

    #[ORM\Column(name: 'device_id', type: 'guid')]
    private string $deviceId;

    #[ORM\Column(name: 'firmware_id', type: 'guid')]
    private string $firmwareId;

    #[ORM\Column(name: 'build_job_id', type: 'guid')]
    private string $buildJobId;

    #[ORM\Column(name: 'strategy', type: 'string', length: 30, enumType: DeploymentStrategy::class,)]
    private DeploymentStrategy $strategy;

    #[ORM\Column(type: 'string', length: 20, enumType: DeploymentStatus::class,)]
    private DeploymentStatus $status;

    #[ORM\Column(name: 'attempt_count', type: 'integer')]
    private int $attemptCount;

    #[ORM\Column(name: 'failure_message', type: 'text', nullable: true)]
    private ?string $failureMessage;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'started_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $startedAt;

    #[ORM\Column(name: 'finished_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $finishedAt;

    #[ORM\Column(name: 'heartbeat_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $heartbeatAt;

    #[ORM\Version]
    #[ORM\Column(name: 'lock_version', type: 'integer')]
    private int $lockVersion;

    private function __construct(string  $id, string $projectId, string  $deviceId, string $firmwareId, string $buildJobId, DeploymentStrategy $strategy,)
    {
        $this->assertUuid($id, 'Deployment ID');
        $this->assertUuid($projectId, 'Project ID');
        $this->assertUuid($deviceId, 'Device ID');
        $this->assertUuid($firmwareId, 'Firmware ID');
        $this->assertUuid($buildJobId, 'Build job ID');

        $this->id = $id;
        $this->projectId = $projectId;
        $this->deviceId = $deviceId;
        $this->firmwareId = $firmwareId;
        $this->buildJobId = $buildJobId;
        $this->strategy = $strategy;

        $this->status = DeploymentStatus::QUEUED;
        $this->attemptCount = 0;
        $this->failureMessage = null;

        $now = new DateTimeImmutable();

        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->startedAt = null;
        $this->finishedAt = null;
        $this->heartbeatAt = null;

        $this->lockVersion = 1;
    }

    public static function create(string $projectId, string $deviceId, string $firmwareId, string $buildJobId, DeploymentStrategy $strategy,): self
    {
        return new self(Uuid::v7()->toRfc4122(), $projectId, $deviceId, $firmwareId, $buildJobId, $strategy,);
    }

    public function start(): void
    {
        if (!$this->status->canStart()) {
            throw new DomainException(sprintf('Deployment "%s" cannot start from status "%s".', $this->id, $this->status->value,));
        }

        $now = new DateTimeImmutable();

        $this->status = DeploymentStatus::RUNNING;
        $this->startedAt = $now;
        $this->heartbeatAt = $now;
        $this->finishedAt = null;
        $this->failureMessage = null;
        ++$this->attemptCount;

        $this->touch($now);
    }

    public function succeed(): void
    {
        if (!$this->status->canComplete()) {
            throw new DomainException(sprintf('Deployment "%s" cannot succeed from status "%s".', $this->id, $this->status->value,));
        }

        $now = new DateTimeImmutable();

        $this->status = DeploymentStatus::SUCCEEDED;
        $this->finishedAt = $now;
        $this->heartbeatAt = null;
        $this->failureMessage = null;

        $this->touch($now);
    }

    public function fail(string $failureMessage): void
    {
        if (!$this->status->canComplete()) {
            throw new DomainException(sprintf('Deployment "%s" cannot fail from status "%s".', $this->id, $this->status->value,));
        }

        $failureMessage = trim($failureMessage);

        if ($failureMessage === '') {
            throw new DomainException('Deployment failure message cannot be empty.',);
        }

        if (mb_strlen($failureMessage) > 5000) {
            throw new DomainException('Deployment failure message cannot exceed 5000 characters.',);
        }

        $now = new DateTimeImmutable();

        $this->status = DeploymentStatus::FAILED;
        $this->finishedAt = $now;
        $this->heartbeatAt = null;
        $this->failureMessage = $failureMessage;

        $this->touch($now);
    }

    public function cancel(): void
    {
        if (!$this->status->canCancel()) {
            throw new DomainException(sprintf('Deployment "%s" cannot be cancelled from status "%s".', $this->id, $this->status->value,));
        }

        $now = new DateTimeImmutable();

        $this->status = DeploymentStatus::CANCELLED;
        $this->finishedAt = $now;
        $this->heartbeatAt = null;

        $this->touch($now);
    }

    public function retry(): void
    {
        if (!$this->status->canRetry()) {
            throw new DomainException(sprintf('Deployment "%s" cannot be retried from status "%s".', $this->id, $this->status->value,));
        }

        $now = new DateTimeImmutable();

        $this->status = DeploymentStatus::QUEUED;
        $this->startedAt = null;
        $this->finishedAt = null;
        $this->failureMessage = null;

        $this->touch($now);
    }

    public function heartbeat(): void
    {
        if ($this->status !== DeploymentStatus::RUNNING) {
            throw new DomainException(sprintf('Deployment "%s" cannot receive a heartbeat from status "%s".', $this->id, $this->status->value,),);
        }

        $now = new DateTimeImmutable();

        $this->heartbeatAt = $now;
        $this->touch($now);
    }

    private function touch(DateTimeImmutable $now): void
    {
        $this->updatedAt = $now;
    }

    private function assertUuid(string $value, string $field): void
    {
        if (!Uuid::isValid($value)) {
            throw new DomainException(sprintf('%s must be a valid UUID.', $field,));
        }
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

    public function getFirmwareId(): string
    {
        return $this->firmwareId;
    }

    public function getBuildJobId(): string
    {
        return $this->buildJobId;
    }

    public function getStrategy(): DeploymentStrategy
    {
        return $this->strategy;
    }

    public function getStatus(): DeploymentStatus
    {
        return $this->status;
    }

    public function getAttemptCount(): int
    {
        return $this->attemptCount;
    }

    public function getFailureMessage(): ?string
    {
        return $this->failureMessage;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getStartedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getHeartbeatAt(): ?DateTimeImmutable
    {
        return $this->heartbeatAt;
    }

    public function getLockVersion(): int
    {
        return $this->lockVersion;
    }
}
