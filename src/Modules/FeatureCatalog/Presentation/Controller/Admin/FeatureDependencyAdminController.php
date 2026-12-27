<?php


declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Controller\Admin;

use App\Modules\FeatureCatalog\Application\Service\FeatureDependencyManagementService;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDependency;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDependencyRepositoryInterface;
use App\Modules\FeatureCatalog\Presentation\Form\Admin\FeatureDependencyFormType as FeatureDependencyFormType;
use DomainException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Throwable;

/**
 * Provides administrative pages for FeatureCatalog dependency relationships.
 *
 * All routes require the platform administrator role.
 */
#[AdminRoute(path: '/feature-catalog/dependencies', name: 'feature_dependency')]
#[IsGranted('ROLE_ADMIN')]
final class FeatureDependencyAdminController extends AbstractController
{
    public function __construct(private readonly FeatureDependencyRepositoryInterface $dependencyRepository, private readonly FeatureDefinitionRepositoryInterface $featureRepository, private readonly FeatureDependencyManagementService $managementService,) {
    }

    /**
     * Displays all registered feature relationships.
     */
    #[AdminRoute(path: '', name: 'index', options: ['methods' => ['GET']])]
    public function index(): Response
    {
        return $this->render('modules/admin/feature_catalog/dependency/index.html.twig', [
            'dependencies' => $this->dependencyRepository->findAllOrdered(),
        ]);
    }

    /**
     * Creates a new relationship between two feature definitions.
     */
    #[AdminRoute(path: '/new', name: 'new', options: ['methods' => ['GET', 'POST']])]
    public function new(Request $request): Response
    {
        $form = $this->createForm(FeatureDependencyFormType::class, ['type' => \App\Modules\FeatureCatalog\Domain\Enum\FeatureDependencyType::REQUIRED, 'description' => '',], ['include_endpoints' => true, 'available_features' => $this->featureRepository->findAllOrdered(),]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->managementService->create($form->getData());

                $this->addFlash('success', 'The feature relationship has been created.');

                return $this->redirectToRoute('admin_dashboard_feature_dependency_index');
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
            catch (Throwable) {
                $this->addFlash('danger', 'The feature relationship could not be created.',);
            }
        }

        return $this->render('modules/admin/feature_catalog/dependency/form.html.twig', [
            'form' => $form,
            'page_title' => 'Create feature relationship',
            'dependency' => null,
        ],);
    }

    /**
     * Updates the type or description of an existing relationship.
     */
    #[AdminRoute(path: '/{id}/edit', name: 'edit', options: ['methods' => ['GET', 'POST']])]
    public function edit(string $id, Request $request): Response
    {
        $dependency = $this->getDependency($id);

        $form = $this->createForm(FeatureDependencyFormType::class, ['type' => $dependency->getType(), 'description' => $dependency->getDescription() ?? '',], ['include_endpoints' => false,],);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->managementService->update($dependency, $form->getData());

                $this->addFlash('success', 'The feature relationship has been updated.');

                return $this->redirectToRoute('admin_dashboard_feature_dependency_index');
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
            catch (Throwable) {
                $this->addFlash('danger', 'The feature relationship could not be updated.',);
            }
        }

        return $this->render('modules/admin/feature_catalog/dependency/form.html.twig', [
            'form' => $form,
            'page_title' => 'Edit feature relationship',
            'dependency' => $dependency,
        ]);
    }

    /**
     * Deletes a relationship after validating its CSRF token.
     */
    #[AdminRoute(path: '/{id}/delete', name: 'delete', options: ['methods' => ['POST']])]
    public function delete(string $id, Request $request): Response
    {
        $dependency = $this->getDependency($id);

        if (!$this->isCsrfTokenValid('delete_feature_dependency_' . $dependency->getId(), $request->getPayload()->getString('_token'),)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $this->managementService->delete($dependency);
            $this->addFlash('success', 'The feature relationship has been deleted.');
        }
        catch (Throwable) {
            $this->addFlash('danger', 'The feature relationship could not be deleted.',);
        }

        return $this->redirectToRoute('admin_dashboard_feature_dependency_index');
    }

    /**
     * Retrieves a dependency or raises a 404 response.
     */
    private function getDependency(string $id): FeatureDependency
    {
        $dependency = $this->dependencyRepository->findById($id);

        if ($dependency === null) {
            throw $this->createNotFoundException('Feature relationship not found.');
        }

        return $dependency;
    }
}
