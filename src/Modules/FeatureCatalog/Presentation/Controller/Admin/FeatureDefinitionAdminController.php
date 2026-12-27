<?php


declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Controller\Admin;

use App\Modules\FeatureCatalog\Application\Service\FeatureDefinitionManagementService;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureLifecycleStatus;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureCategoryRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Presentation\Form\Admin\FeatureDefinitionType;
use InvalidArgumentException;
use JsonException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Provides administrative workflows for feature definitions.
 *
 * Mutations are delegated to FeatureDefinitionManagementService.
 * Lifecycle transitions are explicit POST operations protected by
 * CSRF tokens.
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute(path: '/feature-catalog/features', name: 'feature_definition')]
final class FeatureDefinitionAdminController extends AbstractController
{
    public function __construct(private readonly FeatureDefinitionRepositoryInterface $featureRepository, private readonly FeatureCategoryRepositoryInterface $categoryRepository, private readonly FeatureDefinitionManagementService $managementService,) {
    }

    /**
     * Displays all feature definitions in repository order.
     */
    #[AdminRoute(path: '', name: 'index', options: ['methods' => ['GET']])]
    public function index(): Response
    {
        return $this->render('modules/admin/feature_catalog/feature/index.html.twig', [
            'features' => $this->featureRepository->findAllOrdered(),
        ]);
    }

    /**
     * Creates a new feature definition.
     */
    #[AdminRoute(path: '/new', name: 'new', options: ['methods' => ['GET', 'POST']])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(FeatureDefinitionType::class, ['code' => '', 'name' => '', 'category' => null, 'description' => null, 'metadataJson' => '{}',], ['include_code' => true, 'available_categories' => $this->getActiveCategories(),]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->managementService->create($form->getData());

                $this->addFlash('success', 'The feature definition has been created.');

                return $this->redirectToRoute('admin_dashboard_feature_definition_index');
            }
            catch (InvalidArgumentException | JsonException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('modules/admin/feature_catalog/feature/form.html.twig', [
            'form' => $form,
            'page_title' => 'Create feature definition',
            'submit_label' => 'Create feature',
        ]);
    }

    /**
     * Edits an existing feature definition.
     *
     * The feature code is immutable after creation.
     */
    #[AdminRoute(path: '/{id}/edit', name: 'edit', options: ['requirements' => ['id' => '[0-9a-fA-F-]{36}'], 'methods' => ['GET', 'POST']])]
    public function edit(string $id, Request $request): Response
    {
        $feature = $this->featureRepository->findById($id);

        if ($feature === null) {
            throw $this->createNotFoundException('Feature definition not found.');
        }

        $form = $this->createForm(FeatureDefinitionType::class, ['name' => $feature->getName(), 'category' => $feature->getCategory(), 'description' => $feature->getDescription(), 'metadataJson' => json_encode($feature->getMetadata(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,),], ['include_code' => false, 'available_categories' => $this->getCategoriesForEditing($feature),]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->managementService->update($feature, $form->getData());

                $this->addFlash('success', 'The feature definition has been updated.');

                return $this->redirectToRoute('admin_dashboard_feature_definition_index');
            }
            catch (InvalidArgumentException | JsonException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('modules/admin/feature_catalog/feature/form.html.twig', [
            'form' => $form,
            'page_title' => sprintf('Edit feature: %s', $feature->getName()),
            'submit_label' => 'Save changes',
        ]);
    }

    /**
     * Applies a lifecycle transition to a feature definition.
     *
     * The token is bound to both the feature ID and requested transition,
     * preventing a token for one action from being reused for another.
     */
    #[AdminRoute(path: '/{id}/lifecycle/{transition}', name: 'lifecycle', options: ['requirements' => ['id' => '[0-9a-fA-F-]{36}', 'transition' => 'activate|deprecate|archive|return-to-draft'], 'methods' => ['POST']])]
    public function lifecycle(string $id, string $transition, Request $request,): Response {

        $feature = $this->featureRepository->findById($id);

        if ($feature === null) {
            throw $this->createNotFoundException('Feature definition not found.');
        }

        $tokenId = sprintf('feature_lifecycle_%s_%s', $id, $transition);

        if (!$this->isCsrfTokenValid($tokenId, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {

            $this->managementService->transition($feature, $transition);

            $this->addFlash('success', 'The feature lifecycle status has been updated.');
        }
        catch (InvalidArgumentException $exception) {
            $this->addFlash('danger', $exception->getMessage());
        }

        return $this->redirectToRoute('admin_dashboard_feature_definition_index');
    }

    /**
     * Returns all active categories in repository order.
     *
     * @return list<FeatureCategory>
     */
    private function getActiveCategories(): array
    {
        return array_values(array_filter($this->categoryRepository->findAllOrdered(), static fn (FeatureCategory $category): bool => $category->isActive(),));
    }

    /**
     * Returns active categories and the feature's current category.
     *
     * Keeping the current category available allows an existing feature
     * to be edited without forcing an unrelated category reassignment.
     *
     * @return list<FeatureCategory>
     */
    private function getCategoriesForEditing(FeatureDefinition $feature): array
    {
        $currentCategory = $feature->getCategory();

        return array_values(array_filter($this->categoryRepository->findAllOrdered(), static fn (FeatureCategory $category): bool => $category->isActive() || $category->getId() === $currentCategory->getId(),));
    }
}
