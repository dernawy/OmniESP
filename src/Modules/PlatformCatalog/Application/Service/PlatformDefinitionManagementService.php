<?php

declare(strict_types=1);

namespace App\Modules\PlatformCatalog\Application\Service;

use App\Modules\PlatformCatalog\Domain\Entity\PlatformDefinition;
use App\Modules\PlatformCatalog\Domain\Repository\PlatformDefinitionRepositoryInterface;
use DomainException;

final readonly class PlatformDefinitionManagementService
{
    public function __construct(private PlatformDefinitionRepositoryInterface $platformRepository,) {
    }

    /**
     * Registers a new platform.
     *
     * @throws DomainException When the code already exists.
     */
    public function create(string $code, string $name, string $architecture, ?string $description = null,): PlatformDefinition {
        $normalizedCode = strtoupper(trim($code));

        if ($this->platformRepository->findByCode($normalizedCode) !== null) {
            throw new DomainException(sprintf('Platform "%s" already exists.', $normalizedCode,));
        }

        $platform = PlatformDefinition::create($normalizedCode, $name, $architecture, $description,);

        $this->platformRepository->save($platform);

        return $platform;
    }

    /**
     * Updates descriptive platform information.
     *
     * @throws DomainException When the platform does not exist.
     */
    public function updateDetails(string $platformId, string $name, string $architecture, ?string $description,): PlatformDefinition {
        $platform = $this->requirePlatform($platformId);

        $platform->updateDetails($name, $architecture, $description,);

        $this->platformRepository->save($platform);

        return $platform;
    }

    /**
     * Activates a platform.
     *
     * @throws DomainException When the platform does not exist
     *                         or cannot be activated.
     */
    public function activate(string $platformId): PlatformDefinition
    {
        $platform = $this->requirePlatform($platformId);

        $platform->activate();

        $this->platformRepository->save($platform);

        return $platform;
    }

    /**
     * Deprecates an active platform.
     *
     * @throws DomainException When the platform does not exist
     *                         or cannot be deprecated.
     */
    public function deprecate(string $platformId): PlatformDefinition
    {
        $platform = $this->requirePlatform($platformId);

        $platform->deprecate();

        $this->platformRepository->save($platform);

        return $platform;
    }

    /**
     * Disables a platform.
     *
     * @throws DomainException When the platform does not exist
     *                         or cannot be disabled.
     */
    public function disable(string $platformId): PlatformDefinition
    {
        $platform = $this->requirePlatform($platformId);

        $platform->disable();

        $this->platformRepository->save($platform);

        return $platform;
    }

    private function requirePlatform(string $platformId): PlatformDefinition
    {
        $platform = $this->platformRepository->findById($platformId);

        if ($platform === null) {
            throw new DomainException(sprintf('Platform "%s" does not exist.', $platformId,));
        }

        return $platform;
    }
}
