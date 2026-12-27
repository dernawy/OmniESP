<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Controller\Admin;

use App\Modules\FeatureCatalog\Application\Service\FeatureCategoryManagementService;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureCategory;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureCategoryRepositoryInterface;
use App\Modules\FeatureCatalog\Presentation\Form\Admin\FeatureCategoryType;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Provides administrative workflows for FeatureCatalog categories.
 *
 * All category mutations are delegated to FeatureCategoryManagementService.
 * The controller does not directly modify entity properties.
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute(path: '/feature-catalog/categories', name: 'feature_category')]
final class FeatureCategoryAdminController extends AbstractController
{
    public function __construct(private readonly FeatureCategoryRepositoryInterface $categoryRepository, private readonly FeatureCategoryManagementService $managementService,) {
    }

    /**
     * Displays all categories in configured display order.
     */
    #[AdminRoute(path: '', name: 'index', options: ['methods' => ['GET']])]
    public function index(): Response
    {
        return $this->render('modules/admin/feature_catalog/category/index.html.twig', [
            'categories' => $this->categoryRepository->findAllOrdered(),
        ]);
    }

    /**
     * Creates a new feature category.
     */
    #[AdminRoute(path: '/new', name: 'new', options: ['methods' => ['GET', 'POST']])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(FeatureCategoryType::class, ['code' => '', 'name' => '', 'description' => null, 'parent' => null, 'position' => 0, 'isActive' => true,], ['include_code' => true, 'available_categories' => $this->categoryRepository->findAllOrdered(),],);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {
                $this->managementService->create($form->getData());

                $this->addFlash('success', 'The category has been created.');

                return $this->redirectToRoute('admin_dashboard_feature_category_index');
            }
            catch (InvalidArgumentException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('modules/admin/feature_catalog/category/form.html.twig', [
            'form' => $form,
            'page_title' => 'Create feature category',
            'submit_label' => 'Create category',
        ]);
    }

    /**
     * Edits an existing feature category.
     *
     * The category code is not editable after creation.
     */
    #[AdminRoute(path: '/{id}/edit', name: 'edit', options: ['requirements' => ['id' => '[0-9a-fA-F-]{36}'], 'methods' => ['GET', 'POST']])]
    public function edit(string $id, Request $request): Response
    {
        $category = $this->categoryRepository->findById($id);

        if ($category === null) {
            throw $this->createNotFoundException('Feature category not found.');
        }

        $form = $this->createForm(FeatureCategoryType::class, ['name' => $category->getName(), 'description' => $category->getDescription(), 'parent' => $category->getParent(), 'position' => $category->getPosition(), 'isActive' => $category->isActive(),], ['include_code' => false, 'available_categories' => $this->getAvailableParents($category),],);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->managementService->update($category, $form->getData());

                $this->addFlash('success', 'The category has been updated.');

                return $this->redirectToRoute('admin_dashboard_feature_category_index');
            }
            catch (InvalidArgumentException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('modules/admin/feature_catalog/category/form.html.twig', [
            'form' => $form,
            'page_title' => sprintf('Edit category: %s', $category->getName()),
            'submit_label' => 'Save changes',
        ],);
    }

    /**
     * Returns valid parent choices for the category being edited.
     *
     * The current category and all its descendants are excluded. The
     * entity's changeParent() method still performs the definitive
     * hierarchy and cycle validation.
     *
     * @return list<FeatureCategory>
     */
    private function getAvailableParents(FeatureCategory $category): array
    {
        $excludedIds = [$category->getId() => true];

        $this->collectDescendantIds($category, $excludedIds);

        return array_values(array_filter($this->categoryRepository->findAllOrdered(), static fn (FeatureCategory $candidate): bool => !isset($excludedIds[$candidate->getId()]),));
    }

    /**
     * Recursively collects the identifiers of a category's descendants.
     *
     * @param array<string, bool> $excludedIds Set of excluded category IDs.
     */
    private function collectDescendantIds(FeatureCategory $category, array &$excludedIds,): void {

        foreach ($category->getChildren() as $child) {
            $childId = $child->getId();

            if ($childId === null || isset($excludedIds[$childId])) {
                continue;
            }

            $excludedIds[$childId] = true;
            $this->collectDescendantIds($child, $excludedIds);
        }
    }
}
