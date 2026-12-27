<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Domain\Repository;

use App\Modules\ProjectConfiguration\Domain\Entity\ConfigurationTemplate;
use App\Modules\ProjectConfiguration\Domain\Enum\ConfigurationTemplateStatus;

/**
 * Defines persistence operations for configuration templates.
 */
interface ConfigurationTemplateRepositoryInterface
{
    public function findById(string $id): ?ConfigurationTemplate;

    public function findByCode(string $code): ?ConfigurationTemplate;

    /**
     * @return list<ConfigurationTemplate>
     */
    public function findByStatus(ConfigurationTemplateStatus $status): array;

    public function save(ConfigurationTemplate $template): void;

    public function remove(ConfigurationTemplate $template): void;
}
