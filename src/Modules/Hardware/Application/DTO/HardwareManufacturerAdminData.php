<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\DTO;

use App\Modules\Hardware\Domain\Entity\HardwareManufacturer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Holds manufacturer administration form data independently
 * from the domain entity.
 */
final class HardwareManufacturerAdminData
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 64)]
    #[Assert\Regex(pattern: '/^[a-z0-9][a-z0-9_-]*$/D', message: 'Use lowercase letters, numbers, underscores or hyphens.')]
    public string $code = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    public string $name = '';

    #[Assert\Length(max: 2048)]
    #[Assert\Url(protocols: ['http', 'https'])]
    public ?string $websiteUrl = null;

    #[Assert\Length(max: 10000)]
    public ?string $description = null;

    public bool $isActive = true;

    /**
     * Builds form data from an existing manufacturer.
     */
    public static function fromEntity(HardwareManufacturer $manufacturer): self
    {
        $data = new self();

        $data->code = $manufacturer->getCode();
        $data->name = $manufacturer->getName();
        $data->websiteUrl = $manufacturer->getWebsiteUrl();
        $data->description = $manufacturer->getDescription();
        $data->isActive = $manufacturer->isActive();

        return $data;
    }
}
