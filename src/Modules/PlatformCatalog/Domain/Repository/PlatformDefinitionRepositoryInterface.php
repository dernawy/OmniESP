<?php

declare(strict_types=1);

namespace App\Modules\PlatformCatalog\Domain\Repository;

use App\Modules\PlatformCatalog\Domain\Entity\PlatformDefinition;

interface PlatformDefinitionRepositoryInterface
{
    public function findById(string $id): ?PlatformDefinition;

    public function findByCode(string $code): ?PlatformDefinition;

    /**
     * Returns all platform definitions ordered by name.
     *
     * @return list<PlatformDefinition>
     */
    public function findAll(): array;

    /**
     * Returns active platforms ordered by name.
     *
     * @return list<PlatformDefinition>
     */
    public function findAllActive(): array;

    public function save(PlatformDefinition $platform): void;

    public function remove(PlatformDefinition $platform): void;
}
