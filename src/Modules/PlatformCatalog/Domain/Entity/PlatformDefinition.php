<?php

declare(strict_types=1);

namespace App\Modules\PlatformCatalog\Domain\Entity;

use App\Modules\PlatformCatalog\Domain\Enum\PlatformStatus;
use DateTimeImmutable;
use DomainException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'platform_definitions')]
#[ORM\Index(name: 'idx_platform_definition_status', columns: ['status'])]
#[ORM\UniqueConstraint(name: 'uniq_platform_definition_code', columns: ['code'])]
final class PlatformDefinition
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'code', type: 'string', length: 100)]
    private string $code;

    #[ORM\Column(name: 'name', type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(name: 'architecture', type: 'string', length: 100)]
    private string $architecture;

    #[ORM\Column(name: 'description', type: 'text', nullable: true)]
    private ?string $description;

    #[ORM\Column(name: 'status', type: 'string', length: 20, enumType: PlatformStatus::class,)]
    private PlatformStatus $status;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    private function __construct(string $code, string $name, string $architecture, ?string $description,) {
        $now = new DateTimeImmutable();

        $this->id = Uuid::v7()->toRfc4122();
        $this->code = self::validateCode($code);
        $this->name = self::validateRequiredString($name, 120, 'name');
        $this->architecture = self::validateRequiredString($architecture, 100, 'architecture',);
        $this->description = self::validateDescription($description);
        $this->status = PlatformStatus::DRAFT;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    /**
     * Creates a new platform definition.
     *
     * @throws DomainException When the supplied platform data is invalid.
     */
    public static function create(string $code, string $name, string $architecture, ?string $description = null,): self {
        return new self($code, $name, $architecture, $description,);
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

    public function getArchitecture(): string
    {
        return $this->architecture;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getStatus(): PlatformStatus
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
     * Updates the platform's descriptive information.
     *
     * The platform code is immutable after creation because other
     * modules reference it as a stable integration identifier.
     *
     * @throws DomainException When the supplied information is invalid.
     */
    public function updateDetails(string $name, string $architecture, ?string $description,): void {
        $this->name = self::validateRequiredString($name, 120, 'name');
        $this->architecture = self::validateRequiredString($architecture, 100, 'architecture',);
        $this->description = self::validateDescription($description);

        $this->touch();
    }

    /**
     * Activates the platform.
     *
     * @throws DomainException When the platform cannot be activated.
     */
    public function activate(): void
    {
        if (!$this->status->canBeActivated()) {
            throw new DomainException(sprintf('Platform cannot be activated from status "%s".', $this->status->value,));
        }

        $this->status = PlatformStatus::ACTIVE;
        $this->touch();
    }

    /**
     * Deprecates an active platform.
     *
     * @throws DomainException When the platform cannot be deprecated.
     */
    public function deprecate(): void
    {
        if (!$this->status->canBeDeprecated()) {
            throw new DomainException(sprintf('Platform cannot be deprecated from status "%s".', $this->status->value,));
        }

        $this->status = PlatformStatus::DEPRECATED;
        $this->touch();
    }

    /**
     * Disables a platform.
     *
     * @throws DomainException When the platform is deprecated.
     */
    public function disable(): void
    {
        if ($this->status === PlatformStatus::DEPRECATED) {
            throw new DomainException('A deprecated platform cannot be disabled.',);
        }

        if ($this->status === PlatformStatus::DISABLED) {
            return;
        }

        $this->status = PlatformStatus::DISABLED;
        $this->touch();
    }

    private static function validateCode(string $code): string
    {
        $code = strtoupper(trim($code));

        if (preg_match('/^[A-Z][A-Z0-9_]{1,99}$/D', $code) !== 1) {
            throw new DomainException('Invalid platform code.');
        }

        return $code;
    }

    private static function validateRequiredString(string $value, int $maxLength, string $field,): string {
        $value = trim($value);

        if ($value === '' || mb_strlen($value) > $maxLength || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            throw new DomainException(sprintf('Invalid platform %s.', $field,));
        }

        return $value;
    }

    private static function validateDescription(?string $description,): ?string {
        if ($description === null) {
            return null;
        }

        $description = trim($description);

        if ($description === '' || mb_strlen($description) > 10000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $description) === 1) {
            throw new DomainException('Invalid platform description.');
        }

        return $description;
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}
