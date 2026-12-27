<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Service;

use App\Modules\ProjectConfiguration\Application\DTO\ProjectConfigurationValidationResult;
use App\Modules\ProjectConfiguration\Domain\Entity\ProjectFeatureConfiguration;
use App\Modules\ProjectConfiguration\Domain\Enum\FeatureConfigurationStatus;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectFeatureConfigurationRepositoryInterface;
use DomainException;

/**
 * Manages project feature configuration validation and lifecycle transitions.
 *
 * This service delegates validation to ProjectConfigurationValidationService
 * and synchronizes the configuration statuses with the validation result.
 *
 * READY configurations are not modified automatically. They must be
 * explicitly reopened before further editing.
 */
final readonly class ProjectConfigurationLifecycleService
{
    public function __construct(private ProjectFeatureConfigurationRepositoryInterface $configurationRepository, private ProjectConfigurationValidationService $validationService,) {
    }

    /**
     * Validates every feature configuration belonging to a project and
     * synchronizes its lifecycle status.
     *
     * A successful project-wide validation marks editable configurations
     * as VALID. A failed validation marks them as INVALID.
     *
     * READY configurations remain unchanged because they represent
     * configurations explicitly approved for the next workflow stage.
     *
     * @throws DomainException If the project cannot be validated.
     */
    public function validateAndSynchronize(string $projectId): ProjectConfigurationValidationResult
    {
        $result = $this->validationService->validateProjectConfiguration($projectId);

        $configurations = $this->configurationRepository->findByProject($projectId);

        foreach ($configurations as $configuration) {

            if ($configuration->getStatus() === FeatureConfigurationStatus::READY) {
                continue;
            }

            if ($result->isValid()) {
                $configuration->markValid();
            }
            else
            {
                $configuration->markInvalid();
            }

            $this->configurationRepository->save($configuration);
        }

        return $result;
    }

    /**
     * Marks a previously validated configuration as ready.
     *
     * The configuration must already have VALID status. The aggregate
     * enforces this transition.
     *
     * @throws DomainException If the configuration does not exist.
     * @throws DomainException If the lifecycle transition is not permitted.
     */
    public function markReady(string $configurationId): void
    {
        $configuration = $this->getConfiguration($configurationId);

        $configuration->markReady();

        $this->configurationRepository->save($configuration);
    }
    /**
     * Marks every valid feature configuration belonging to a project as ready.
     *
     * Configurations already marked as READY are left unchanged.
     *
     * @throws \DomainException When a configuration is not valid.
     */
    public function markProjectReady(string $projectId): void
    {
        $configurations = $this->configurationRepository->findByProject($projectId);

        foreach ($configurations as $configuration) {
            if ($configuration->getStatus() === FeatureConfigurationStatus::READY) {
                continue;
            }

            if ($configuration->getStatus() !== FeatureConfigurationStatus::VALID) {
                throw new \DomainException(sprintf('Project feature configuration "%s" is not valid and cannot be marked ready.', $configuration->getId()));
            }

            $configuration->markReady();

            $this->configurationRepository->save($configuration);
        }
    }

    /**
     * Reopens a configuration for editing.
     *
     * Reopening changes its status to DRAFT. This ensures that a previously
     * validated or ready configuration cannot silently retain its old
     * validation status after editing begins.
     *
     * @throws DomainException If the configuration does not exist.
     */
    public function reopen(string $configurationId): void
    {
        $configuration = $this->getConfiguration($configurationId);

        $configuration->reopen();

        $this->configurationRepository->save($configuration);
    }

    /**
     * Retrieves a configuration or throws an exception.
     *
     * @throws DomainException If the configuration does not exist.
     */
    private function getConfiguration(string $configurationId): ProjectFeatureConfiguration
    {
        $configuration = $this->configurationRepository->findById($configurationId);

        if ($configuration === null) {
            throw new DomainException(sprintf('Project feature configuration "%s" was not found.', $configurationId,));
        }

        return $configuration;
    }
}
