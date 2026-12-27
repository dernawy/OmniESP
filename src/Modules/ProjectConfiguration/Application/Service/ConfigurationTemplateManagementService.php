<?php

declare(strict_types=1);

namespace App\Modules\ProjectConfiguration\Application\Service;

use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use App\Modules\ProjectConfiguration\Domain\Entity\ConfigurationTemplate;
use App\Modules\ProjectConfiguration\Domain\Entity\ConfigurationTemplateFeature;
use App\Modules\ProjectConfiguration\Domain\Repository\ConfigurationTemplateRepositoryInterface;
use Doctrine\DBAL\Exception;
use DomainException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Manages reusable configuration templates and applies them to projects.
 *
 * Templates store FeatureCatalog references and parameter codes. This service
 * resolves those references against the current catalog before activation
 * and before applying a template to a project.
 */
final readonly class ConfigurationTemplateManagementService
{
    public function __construct(private EntityManagerInterface $entityManager, private ConfigurationTemplateRepositoryInterface $templateRepository, private FeatureDefinitionRepositoryInterface $featureRepository, private FeatureParameterDefinitionRepositoryInterface $parameterRepository, private FeatureSelectionManagementService $featureSelectionService, private FeatureParameterValueManagementService $parameterValueService,) {
    }

    /**
     * Creates and persists a new draft template.
     */
    public function createTemplate(string $code, string $name, ?string $description = null,): ConfigurationTemplate {

        if ($this->templateRepository->findByCode($code) !== null) {
            throw new DomainException('A configuration template with this code already exists.');
        }

        $template = new ConfigurationTemplate($code, $name, $description);
        $this->templateRepository->save($template);

        return $template;
    }

    /**
     * Adds a feature and its reusable parameter values to a draft template.
     *
     * @param array<string, mixed> $parameterValues Parameter codes mapped to values.
     */
    public function addFeature(string $templateId, string $featureDefinitionId, array $parameterValues = [], int $position = 0,): ConfigurationTemplateFeature {

        $template = $this->getTemplate($templateId);

        $feature = $template->addFeature($featureDefinitionId, $parameterValues, $position,);

        $this->templateRepository->save($template);

        return $feature;
    }

    /**
     * Removes a feature entry from a draft template.
     */
    public function removeFeature(string $templateId, string $featureEntryId,): void {

        $template = $this->getTemplate($templateId);
        $template->removeFeature($featureEntryId);
        $this->templateRepository->save($template);
    }

    /**
     * Validates all template feature references and parameter values.
     *
     * This method does not modify the template or persist any changes.
     */
    public function validateTemplate(string $templateId): void
    {
        $template = $this->getTemplate($templateId);

        foreach ($template->getFeatures() as $templateFeature) {
            $this->resolveAndValidateFeature($templateFeature);
        }
    }

    /**
     * Validates a draft template and activates it.
     *
     * A template cannot become active while it contains unknown, deprecated,
     * unavailable or invalid FeatureCatalog references.
     */
    public function activateTemplate(string $templateId): void
    {
        $template = $this->getTemplate($templateId);

        foreach ($template->getFeatures() as $templateFeature) {
            $this->resolveAndValidateFeature($templateFeature);
        }

        $template->activate();
        $this->templateRepository->save($template);
    }

    /**
     * Archives an active template.
     */
    public function archiveTemplate(string $templateId): void
    {
        $template = $this->getTemplate($templateId);
        $template->archive();
        $this->templateRepository->save($template);
    }

    /**
     * Creates a new draft version from an active template.
     */
    public function createNextDraftVersion(string $templateId): ConfigurationTemplate
    {
        $template = $this->getTemplate($templateId);
        $draft = $template->createNextDraftVersion();

        if ($this->templateRepository->findByCode($draft->getCode()) !== null) {
            throw new DomainException('The next template version already exists.',);
        }

        $this->templateRepository->save($draft);

        return $draft;
    }

    /**
     * Applies an active template to a project as one database transaction.
     *
     * All feature and parameter references are validated before the transaction
     * starts. If any project operation fails, all changes made by this application
     * attempt are rolled back.
     *
     * Device assignments are intentionally not copied because they are
     * project-specific.
     *
     * @return list<string> Created ProjectFeatureConfiguration identifiers.
     * @throws Exception|\Throwable
     */
    public function applyTemplate(string $templateId, string $projectId,): array {

        $template = $this->getTemplate($templateId);

        if (!$template->getStatus()->isSelectable()) {
            throw new DomainException('Only active templates can be applied.');
        }

        $resolvedFeatures = [];

        // Validate all template references before creating any project records.
        foreach ($template->getFeatures() as $templateFeature) {
            $resolvedFeatures[] = ['templateFeature' => $templateFeature, 'resolved' => $this->resolveAndValidateFeature($templateFeature),];
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();

        try {

            $configurationIds = [];

            foreach ($resolvedFeatures as $entry) {
                /** @var ConfigurationTemplateFeature $templateFeature */
                $templateFeature = $entry['templateFeature'];

                $resolved = $entry['resolved'];

                $configuration = $this->featureSelectionService->selectFeature($projectId, $templateFeature->getFeatureDefinitionId(), $templateFeature->getPosition(),);

                foreach ($resolved['parameters'] as $parameter) {
                    $this->parameterValueService->setParameterValue($configuration->getId(), $parameter['definition']->getId(), $parameter['value'],);
                }

                $configurationIds[] = $configuration->getId();
            }

            $connection->commit();

            return $configurationIds;
        }
        catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    /**
     * Resolves a template feature and validates all its stored parameter values.
     *
     * @return array{
     *     feature: \App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition,
     *     parameters: list<array{
     *         definition: \App\Modules\FeatureCatalog\Domain\Entity\FeatureParameterDefinition,
     *         value: mixed
     *     }>
     * }
     */
    private function resolveAndValidateFeature(ConfigurationTemplateFeature $templateFeature,): array {

        $feature = $this->featureRepository->findById($templateFeature->getFeatureDefinitionId(),);

        if ($feature === null || !$feature->isSelectable()) {
            throw new DomainException(sprintf('Feature definition "%s" is missing or is not selectable.', $templateFeature->getFeatureDefinitionId(),),);
        }

        $resolvedParameters = [];

        foreach ($templateFeature->getParameterValues() as $parameterCode => $value) {
            $parameter = $this->parameterRepository->findByFeatureAndCode($feature, $parameterCode,);

            if ($parameter === null) {
                throw new DomainException(sprintf('Parameter "%s" no longer exists in feature "%s".', $parameterCode, $feature->getCode(),),);
            }

            $parameter->validateValue($value);

            $resolvedParameters[] = ['definition' => $parameter, 'value' => $value,];
        }

        return ['feature' => $feature, 'parameters' => $resolvedParameters,];
    }

    /**
     * Retrieves a template or throws when it does not exist.
     */
    private function getTemplate(string $templateId): ConfigurationTemplate
    {
        $template = $this->templateRepository->findById($templateId);

        if ($template === null) {
            throw new DomainException(sprintf('Configuration template "%s" was not found.', $templateId),);
        }

        return $template;
    }
}
