<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Domain\Entity;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use DomainException;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'firmware_configuration_revisions')]
#[ORM\UniqueConstraint(name: 'uniq_firmware_configuration_revision_number', columns: ['firmware_id', 'revision_number'])]
#[ORM\Index(name: 'idx_firmware_configuration_revision_created', columns: ['firmware_id', 'created_at'])]
final class FirmwareConfigurationRevision
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\Column(name: 'firmware_id', type: 'guid')]
    private string $firmwareId;

    #[ORM\Column(name: 'revision_number', type: 'integer')]
    private int $revisionNumber;

    #[ORM\Column(type: 'json')]
    private array $configuration;

    #[ORM\Column(length: 64)]
    private string $checksum;

    #[ORM\Column(name: 'created_by_user_id', type: 'guid', nullable: true)]
    private ?string $createdByUserId;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    private function __construct(string $firmwareId, int $revisionNumber, FirmwareGenerationConfiguration $configuration, ?string $createdByUserId,) {
        if (!Uuid::isValid($firmwareId)) {
            throw new InvalidArgumentException('Firmware configuration revision requires a valid firmware UUID.');
        }

        if ($revisionNumber < 1) {
            throw new InvalidArgumentException('Firmware configuration revision number must be positive.');
        }

        if ($createdByUserId !== null && !Uuid::isValid($createdByUserId)) {
            throw new InvalidArgumentException('Configuration revision creator must be a valid user UUID.');
        }

        $this->id = Uuid::v7()->toRfc4122();
        $this->firmwareId = strtolower($firmwareId);
        $this->revisionNumber = $revisionNumber;
        $this->configuration = $configuration->toArray();
        $this->checksum = self::calculateChecksum($this->configuration);
        $this->createdByUserId = $createdByUserId !== null ? strtolower($createdByUserId) : null;
        $this->createdAt = new DateTimeImmutable();
    }

    public static function create(string $firmwareId, int $revisionNumber, FirmwareGenerationConfiguration $configuration, ?string $createdByUserId = null,): self {
        return new self($firmwareId, $revisionNumber, $configuration, $createdByUserId);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getFirmwareId(): string
    {
        return $this->firmwareId;
    }

    public function getRevisionNumber(): int
    {
        return $this->revisionNumber;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function getCreatedByUserId(): ?string
    {
        return $this->createdByUserId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getConfiguration(): FirmwareGenerationConfiguration
    {
        return new FirmwareGenerationConfiguration(
            FirmwareTargetType::from($this->configuration['target_type']),
            $this->configuration['platform_code'],
            $this->configuration['target_code'],
            $this->configuration['toolchain_code'],
            $this->configuration['framework_code'],
            $this->configuration['options'] ?? [],
        );
    }

    /**
     * Returns the persisted configuration representation.
     *
     * @return array<string, mixed>
     */
    public function getConfigurationData(): array
    {
        return $this->configuration;
    }

    public function verifyIntegrity(): bool
    {
        return hash_equals($this->checksum, self::calculateChecksum($this->configuration));
    }

    /**
     * Calculates a stable SHA-256 checksum for the canonical configuration.
     *
     * @param array<string, mixed> $configuration
     */
    private static function calculateChecksum(array $configuration): string
    {
        try {
            $json = json_encode(
                $configuration,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
            );

            return hash('sha256', $json);
        } catch (JsonException $exception) {
            throw new DomainException('Firmware configuration revision cannot be encoded.', previous: $exception);
        }
    }
}
