<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Application\DTO;

use App\Modules\Hardware\Domain\Entity\HardwareFamily;
use App\Modules\Hardware\Domain\Enum\HardwarePlatformType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Transfers hardware family form data from the administration interface
 * to the application layer.
 *
 * This DTO is deliberately separate from the domain entity:
 * administrators can submit form data without bypassing domain rules.
 */
final class HardwareFamilyAdminData
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 64)]
    #[Assert\Regex(pattern: '/^[a-z0-9][a-z0-9_-]*$/D', message: 'The code may contain lowercase letters, numbers, underscores and hyphens.')]
    public string $code = '';

    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    public string $name = '';

    #[Assert\NotNull]
    public ?HardwarePlatformType $platformType = HardwarePlatformType::MICROCONTROLLER;

    #[Assert\Length(max: 10000)]
    public ?string $description = null;

    #[Assert\PositiveOrZero]
    public int $sortOrder = 0;

    public bool $isActive = true;

    /**
     * Creates administration data from an existing domain entity.
     */
    public static function fromEntity(HardwareFamily $family): self
    {
        $data = new self();

        $data->code = $family->getCode();
        $data->name = $family->getName();
        $data->platformType = $family->getPlatformType();
        $data->description = $family->getDescription();
        $data->sortOrder = $family->getSortOrder();
        $data->isActive = $family->isActive();

        return $data;
    }
}
