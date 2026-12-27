<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Controller\Admin;

use App\Modules\FeatureCatalog\Application\Service\FeatureParameterDefinitionManagementService;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureParameterDefinition;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureParameterDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Presentation\Form\Admin\FeatureParameterDefinitionType;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Throwable;

/**
 * Provides administration workflows for feature parameter definitions.
 *
 * Parameters are always managed in the context of their owning feature.
 */
#[AdminRoute(path: '/feature-catalog/features/{featureId}/parameters', name: 'feature_parameter')]
#[IsGranted('ROLE_ADMIN')]
final class FeatureParameterDefinitionAdminController extends AbstractController
{
    public function __construct(private readonly FeatureDefinitionRepositoryInterface $featureRepository, private readonly FeatureParameterDefinitionRepositoryInterface $parameterRepository, private readonly FeatureParameterDefinitionManagementService $managementService,) {
    }

    /**
     * Lists the parameters belonging to a feature.
     */
    #[AdminRoute(path: '', name: 'index', options: ['methods' => ['GET']])]
    public function index(string $featureId): Response
    {
        $feature = $this->getFeature($featureId);

        return $this->render('modules/admin/feature_catalog/parameter/index.html.twig', [
            'feature' => $feature,
            'parameters' => $this->parameterRepository->findByFeature($feature),
        ]);
    }

    /**
     * Creates a new parameter definition for a feature.
     */
    #[AdminRoute(path: '/new', name: 'new', options: ['methods' => ['GET', 'POST']])]
    public function new(Request $request, string $featureId): Response
    {
        $feature = $this->getFeature($featureId);

        $form = $this->createForm(FeatureParameterDefinitionType::class, [
            'code'                => '',
            'name'                => '',
            'description'         => '',
            'dataType'            => null,
            'isRequired'          => false,
            'defaultValueJson'    => '',
            'validationRulesJson' => '{}',
            'allowedValuesJson'   => '',
            'unit'                => '',
            'position'            => 0,
            'isAdvanced'          => false,
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->managementService->create($feature, $form->getData());

                $this->addFlash('success', 'The parameter was created successfully.');

                return $this->redirectToRoute('admin_dashboard_feature_parameter_index', [
                    'featureId' => $featureId,
                ]);
            }
            catch (Throwable $exception) {
                $this->addFlash('danger', $this->getSafeErrorMessage($exception));
            }
        }

        return $this->render('modules/admin/feature_catalog/parameter/form.html.twig', [
            'feature' => $feature,
            'parameter' => null,
            'form' => $form,
            'page_title' => 'Create parameter',
        ]);
    }

    /**
     * Updates an existing parameter definition.
     */
    #[AdminRoute(path: '/{parameterId}/edit', name: 'edit', options: ['methods' => ['GET', 'POST']])]
    public function edit(Request $request, string $featureId, string $parameterId,): Response {
        $feature = $this->getFeature($featureId);
        $parameter = $this->getFeatureParameter($feature, $parameterId);

        $form = $this->createForm(FeatureParameterDefinitionType::class, $this->buildFormData($parameter), ['is_edit' => true],);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->managementService->update($parameter, $form->getData());

                $this->addFlash('success', 'The parameter was updated successfully.');

                return $this->redirectToRoute('admin_dashboard_feature_parameter_index', [
                    'featureId' => $featureId,
                ]);
            }
            catch (Throwable $exception) {
                $this->addFlash('danger', $this->getSafeErrorMessage($exception));
            }
        }

        return $this->render('modules/admin/feature_catalog/parameter/form.html.twig', [
            'feature' => $feature,
            'parameter' => $parameter,
            'form' => $form,
            'page_title' => 'Edit parameter',
        ]);
    }

    /**
     * Deletes a parameter after validating the CSRF token.
     */
    #[AdminRoute(path: '/{parameterId}/delete', name: 'delete', options: ['methods' => ['POST']])]
    public function delete(Request $request, string $featureId, string $parameterId,): Response {
        $feature = $this->getFeature($featureId);
        $parameter = $this->getFeatureParameter($feature, $parameterId);

        if (!$this->isCsrfTokenValid('delete_feature_parameter_'.$parameter->getId(), $request->request->getString('_token'),)) {
            throw $this->createAccessDeniedException('Invalid security token.');
        }

        try {

            $this->managementService->delete($parameter);
            $this->addFlash('success', 'The parameter was deleted successfully.');
        }
        catch (Throwable $exception) {
            $this->addFlash('danger', $this->getSafeErrorMessage($exception));
        }

        return $this->redirectToRoute('admin_dashboard_feature_parameter_index', [
            'featureId' => $featureId,
        ]);
    }

    /**
     * Finds a feature or returns a 404 response.
     */
    private function getFeature(string $featureId): FeatureDefinition
    {
        return $this->featureRepository->findById($featureId) ?? throw $this->createNotFoundException('Feature definition not found.');
    }

    /**
     * Finds a parameter and verifies that it belongs to the selected feature.
     */
    private function getFeatureParameter(FeatureDefinition $feature, string $parameterId,): FeatureParameterDefinition {
        $parameter = $this->parameterRepository->findById($parameterId);

        if ($parameter === null || $parameter->getFeature()->getId() !== $feature->getId()) {
            throw $this->createNotFoundException('Feature parameter not found.');
        }

        return $parameter;
    }

    /**
     * Builds the editable form data from an existing parameter.
     *
     * @return array<string, mixed>
     * @throws \JsonException
     */
    private function buildFormData(FeatureParameterDefinition $parameter): array
    {
        return [
            'code'                => $parameter->getCode(),
            'name'                => $parameter->getName(),
            'description'         => $parameter->getDescription(),
            'dataType'            => $parameter->getDataType(),
            'isRequired'          => $parameter->isRequired(),
            'defaultValueJson'    => $this->encodeJson($parameter->getDefaultValue()),
            'validationRulesJson' => $this->encodeJsonObject($parameter->getValidationRules()),
            'allowedValuesJson'   => $this->encodeJson($parameter->getAllowedValues()),
            'unit'                => $parameter->getUnit(),
            'position'            => $parameter->getPosition(),
            'isAdvanced'          => $parameter->isAdvanced(),
        ];
    }

    /**
     * Encodes a value for display in a JSON textarea.
     */
    private function encodeJson(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,);
    }

    /**
     * Encodes validation rules as a JSON object, including when empty.
     *
     * @param array<string, mixed> $rules
     */
    private function encodeJsonObject(array $rules): string
    {
        return json_encode((object) $rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,);
    }

    /**
     * Returns a safe error message for the administrator.
     */
    private function getSafeErrorMessage(Throwable $exception): string
    {
        if ($exception instanceof InvalidArgumentException) {
            return $exception->getMessage();
        }

        return 'The operation could not be completed. Check whether the parameter is referenced by another record and consult the application logs.';
    }
}
