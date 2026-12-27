<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Infrastructure\Persistence\Doctrine\Repository;

use App\Modules\ProjectConfiguration\Domain\Entity\ConfigurationTemplate;
use App\Modules\ProjectConfiguration\Domain\Enum\ConfigurationTemplateStatus;
use App\Modules\ProjectConfiguration\Domain\Repository\ConfigurationTemplateRepositoryInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Doctrine implementation of the configuration template repository.
 *
 * This repository persists template aggregates and their feature entries.
 */
final class DoctrineConfigurationTemplateRepository extends ServiceEntityRepository implements ConfigurationTemplateRepositoryInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ConfigurationTemplate::class);
    }

    /**
     * Finds a configuration template by its identifier.
     *
     * @param string $id The template UUID.
     *
     * @return ConfigurationTemplate|null The matching template, or null when
     *                                     no template exists.
     */
    public function findById(string $id): ?ConfigurationTemplate
    {
        $result = $this->find($id);

        return $result instanceof ConfigurationTemplate ? $result : null;
    }

    /**
     * Finds a configuration template by its normalized code.
     *
     * The supplied code is trimmed and converted to lowercase before querying
     * the database.
     *
     * @param string $code The template code.
     *
     * @return ConfigurationTemplate|null The matching template, or null when
     *                                     no template exists.
     */
    public function findByCode(string $code): ?ConfigurationTemplate
    {
        $result = $this->findOneBy(['code' => strtolower(trim($code)),]);

        return $result instanceof ConfigurationTemplate ? $result : null;
    }

    /**
     * @return list<ConfigurationTemplate>
     */
    public function findByStatus(ConfigurationTemplateStatus $status): array
    {
        return $this->findBy(['status' => $status], ['name' => 'ASC'],);
    }

    public function save(ConfigurationTemplate $template): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist($template);
        $entityManager->flush();
    }

    public function remove(ConfigurationTemplate $template): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->remove($template);
        $entityManager->flush();
    }
}
