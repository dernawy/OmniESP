<?php

declare(strict_types=1);

namespace App\Modules\Project\Presentation\Controller;

use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use App\Modules\Project\Application\Service\ProjectAccessAuthorizationService;
use App\Modules\ProjectConfiguration\Application\Service\FeatureParameterValueManagementService;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationWizardService;
use App\Modules\User\Domain\Entity\User;
use DomainException;
use InvalidArgumentException;
use JsonException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/{_locale<%app.supported_locales%>}/projects/{projectId}/configurations/{configurationId}/parameters')]
final class ProjectFeatureParameterController extends AbstractController
{
    public function __construct(private readonly ProjectAccessAuthorizationService $projectAuthorization, private readonly ProjectConfigurationWizardService $configurationWizard, private readonly FeatureParameterValueManagementService $parameterValueManagement, private readonly FeatureDefinitionRepositoryInterface $featureRepository, private readonly FeatureParameterDefinitionRepositoryInterface $parameterRepository,) {
    }

    #[Route('', name: 'app_project_feature_parameters', methods: ['GET', 'POST'])]
    public function manage(Request $request, string $projectId, string $configurationId, string $_locale): Response {

        $user = $this->requireUser();
        $this->assertCanEditProject($projectId, $user);

        $state = $this->configurationWizard->getState($projectId);
        $configuration = null;

        foreach ($state->getConfigurations() as $candidate) {

            if ($candidate->getId() === $configurationId) {
                $configuration = $candidate;
                break;
            }
        }

        if ($configuration === null) {
            throw $this->createNotFoundException('Feature configuration not found.');
        }

        $feature = $this->featureRepository->findById($configuration->getFeatureDefinitionId());

        if ($feature === null) {
            throw $this->createNotFoundException('Feature definition not found.');
        }

        $definitions = $this->parameterRepository->findByFeature($feature);
        $valuesByDefinition = [];

        foreach ($configuration->getParameterValues() as $parameterValue) {
            $valuesByDefinition[$parameterValue->getParameterDefinitionId()] = $parameterValue->getValue();
        }

        $error = null;

        if ($request->isMethod('POST')) {

            if (!$this->isCsrfTokenValid('edit_feature_parameters_' . $configurationId, (string) $request->request->get('_token', ''))) {

                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            $parameterId = (string) $request->request->get('parameter_id', '');

            $operation = (string) $request->request->get('operation', 'save');

            $parameter = null;

            foreach ($definitions as $definition) {

                if ($definition->getId() === $parameterId) {
                    $parameter = $definition;
                    break;
                }
            }

            if ($parameter === null) {
                throw $this->createNotFoundException('Parameter definition not found.');
            }

            try {

                if ($operation === 'remove') {

                    $this->parameterValueManagement->removeParameterValue($configurationId, $parameterId);

                    $this->addFlash('success', 'Parameter value removed successfully.');
                }
                elseif ($operation === 'save') {

                    $value = $this->convertSubmittedValue((string) $parameter->getDataType()->value, (string) $request->request->get('parameter_value', ''));

                    $this->parameterValueManagement->setParameterValue($configurationId, $parameterId, $value);

                    $this->addFlash('success', 'Parameter value saved successfully.');
                }
                else
                {
                    throw new InvalidArgumentException('Unsupported parameter operation.');
                }

                return $this->redirectToRoute(
                    'app_project_feature_parameters',
                    [
                        '_locale' => $_locale,
                        'projectId' => $projectId,
                        'configurationId' => $configurationId,
                    ]
                );
            }
            catch (DomainException |InvalidArgumentException |JsonException $exception) {
                $error = $exception->getMessage();
            }
        }

        $parameterRows = [];

        foreach ($definitions as $definition) {

            $parameterId = $definition->getId();
            $hasValue = array_key_exists($parameterId, $valuesByDefinition);

            $currentValue = $hasValue ? $valuesByDefinition[$parameterId] : null;

            if (is_array($currentValue) || is_object($currentValue)) {
                $displayValue = json_encode($currentValue, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            }
            elseif (is_bool($currentValue)) {
                $displayValue = $currentValue ? 'true' : 'false';
            }
            elseif ($currentValue === null) {
                $displayValue = '';
            }
            else
            {
                $displayValue = (string) $currentValue;
            }

            $parameterRows[] = [
                'definition' => $definition,
                'hasValue' => $hasValue,
                'displayValue' => $displayValue,
                'dataType' => $definition->getDataType()->value,
            ];
        }

        return $this->render(
            'project_workspace/feature_parameters.html.twig',
            [
                'projectId' => $projectId,
                'configuration' => $configuration,
                'feature' => $feature,
                'parameters' => $parameterRows,
                'error' => $error,
                'locale' => $_locale,
            ],
            new Response(status: $error !== null ? 422 : 200)
        );
    }

    /**
     * Converts submitted HTML form values into their declared parameter types.
     *
     * The management service remains responsible for authoritative validation.
     *
     * @throws InvalidArgumentException
     * @throws JsonException
     */
    private function convertSubmittedValue(string $dataType, string $rawValue): mixed {

        return match (strtoupper($dataType)) {
            'STRING', 'URL', 'ENUM' => $rawValue,

            'INTEGER' => $this->parseInteger($rawValue),

            'DECIMAL' => $this->parseDecimal($rawValue),

            'BOOLEAN' => match ($rawValue) {
                '1' => true,
                '0' => false,
                default => throw new InvalidArgumentException('Select a valid boolean value.'),
            },

            'JSON' => json_decode($rawValue, true, 512, JSON_THROW_ON_ERROR),

            default => throw new InvalidArgumentException('Unsupported parameter data type.'),
        };
    }

    private function parseInteger(string $value): int
    {
        $parsed = filter_var($value, FILTER_VALIDATE_INT);

        if ($parsed === false) {
            throw new InvalidArgumentException('Enter a valid integer.');
        }

        return $parsed;
    }

    private function parseDecimal(string $value): float
    {
        if ($value === '' || !is_numeric($value)) {
            throw new InvalidArgumentException('Enter a valid decimal number.');
        }

        $parsed = (float) $value;

        if (!is_finite($parsed)) {
            throw new InvalidArgumentException('The decimal value must be finite.');
        }

        return $parsed;
    }

    private function requireUser(): User
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Authentication is required.');
        }

        return $user;
    }

    private function assertCanEditProject(string $projectId, User $user): void {

        try {
            $this->projectAuthorization->assertCanEdit($projectId, $user->getId());
        }
        catch (DomainException) {
            throw $this->createNotFoundException('Project not found.');
        }
    }
}
