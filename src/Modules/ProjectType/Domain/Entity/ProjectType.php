<?php

declare(strict_types=1);

namespace App\Modules\ProjectType\Domain\Entity;

use App\Modules\ProjectType\Domain\Enum\ProjectTypeStatus;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeCode;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeDescription;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeName;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use DomainException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'project_types')]
#[ORM\UniqueConstraint(name: 'uniq_project_type_code', columns: ['code'])]
#[ORM\Index(name: 'idx_project_type_status', columns: ['status'])]
class ProjectType
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(length: 64)]
    private string $code;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(type: 'string', length: 20, enumType: ProjectTypeStatus::class)]
    private ProjectTypeStatus $status;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    private function __construct(ProjectTypeCode $code, ProjectTypeName $name, ProjectTypeDescription $description,) {

        $now = new DateTimeImmutable();

        $this->id = Uuid::v7()->toRfc4122();
        $this->code = $code->getValue();
        $this->name = $name->getValue();
        $this->description = $description->getValue();
        $this->status = ProjectTypeStatus::DRAFT;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Creates a new project type in DRAFT status.
     */
    public static function create(
        ProjectTypeCode $code,
        ProjectTypeName $name,
        ProjectTypeDescription $description,
    ): self {
        return new self($code, $name, $description);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getStatus(): ProjectTypeStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Determines whether projects may select this type.
     */
    public function isSelectable(): bool
    {
        return $this->status->isSelectable();
    }

    /**
     * Changes the display name.
     *
     * @throws DomainException When the type is not editable.
     */
    public function rename(ProjectTypeName $name): void
    {
        $this->assertEditable();

        if ($this->name === $name->getValue()) {
            return;
        }

        $this->name = $name->getValue();
        $this->touch();
    }

    /**
     * Changes the optional description.
     *
     * @throws DomainException When the type is not editable.
     */
    public function changeDescription(
        ProjectTypeDescription $description
    ): void {
        $this->assertEditable();

        if ($this->description === $description->getValue()) {
            return;
        }

        $this->description = $description->getValue();
        $this->touch();
    }

    /**
     * Activates a draft project type.
     *
     * @throws DomainException When the type is not in DRAFT status.
     */
    public function activate(): void
    {
        if ($this->status !== ProjectTypeStatus::DRAFT) {
            throw new DomainException(
                'Only draft project types can be activated.'
            );
        }

        $this->status = ProjectTypeStatus::ACTIVE;
        $this->touch();
    }

    /**
     * Deprecates an active project type.
     *
     * Existing projects may continue referencing its code,
     * but new projects cannot select it.
     *
     * @throws DomainException When the type is not ACTIVE.
     */
    public function deprecate(): void
    {
        if (!$this->status->canBeDeprecated()) {
            throw new DomainException(
                'Only active project types can be deprecated.'
            );
        }

        $this->status = ProjectTypeStatus::DEPRECATED;
        $this->touch();
    }

    /**
     * Archives a draft or deprecated project type.
     *
     * @throws DomainException When the type cannot be archived.
     */
    public function archive(): void
    {
        if (!$this->status->canBeArchived()) {
            throw new DomainException(
                'Only draft or deprecated project types can be archived.'
            );
        }

        $this->status = ProjectTypeStatus::ARCHIVED;
        $this->touch();
    }

    /**
     * Ensures that the project type can still be edited.
     *
     * @throws DomainException When the type is deprecated or archived.
     */
    private function assertEditable(): void
    {
        if (!$this->status->isEditable()) {
            throw new DomainException(
                'Deprecated or archived project types cannot be edited.'
            );
        }
    }

    /**
     * Updates the modification timestamp.
     */
    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
