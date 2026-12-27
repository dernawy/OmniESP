<?php

declare(strict_types=1);

namespace App\Modules\FeatureCatalog\Presentation\Controller\Admin;

use App\Modules\FeatureCatalog\Application\Service\FeatureProviderManagementService;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureDefinition;
use App\Modules\FeatureCatalog\Domain\Entity\FeatureProvider;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureProviderType;
use App\Modules\FeatureCatalog\Domain\Enum\FeatureSupportLevel;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\FeatureCatalog\Domain\Repository\FeatureProviderRepositoryInterface;
use App\Modules\FeatureCatalog\Presentation\Form\Admin\FeatureProviderFormType;
use DomainException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Throwable;

/**
 * Provides provider administration pages for an individual feature.
 *
 * Provider records are managed within their owning feature context.
 * Every route is restricted to platform administrators.
 */
#[AdminRoute(path: '/feature-catalog/features/{featureId}/providers', name: 'feature_provider')]
#[IsGranted('ROLE_ADMIN')]
final class FeatureProviderAdminController extends AbstractController
{
    public function __construct(private readonly FeatureDefinitionRepositoryInterface $featureRepository, private readonly FeatureProviderRepositoryInterface $providerRepository, private readonly FeatureProviderManagementService $managementService,) {
    }

    /**
     * Lists providers registered for a feature.
     */
    #[AdminRoute(path: '', name: 'index', options: ['methods' => ['GET']])]
    public function index(string $featureId): Response
    {
        $feature = $this->getFeature($featureId);

        return $this->render('modules/admin/feature_catalog/provider/index.html.twig', [
            'feature' => $feature,
            'providers' => $this->providerRepository->findByFeature($feature),
        ],);
    }

    /**
     * Creates a provider for the selected feature.
     */
    #[AdminRoute(path: '/new', name: 'new', options: ['methods' => ['GET', 'POST']])]
    public function new(string $featureId, Request $request): Response
    {
        $feature = $this->getFeature($featureId);

        $form = $this->createForm(
            FeatureProviderFormType::class,
            [
                'code' => '',
                'name' => '',
                'providerType' => FeatureProviderType::LIBRARY,
                'platformCode' => '',
                'supportLevel' => FeatureSupportLevel::CATALOGUED,
                'description' => '',
                'frameworkName' => '',
                'toolchainName' => '',
                'versionConstraint' => '',
                'metadataJson' => '{}',
                'isEnabled' => true,
            ],
            [
                'is_edit' => false,
            ],
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->managementService->create($feature, $form->getData());

                $this->addFlash('success', 'The provider has been created.');

                return $this->redirectToRoute(
                    'admin_dashboard_feature_provider_index',
                    ['featureId' => $featureId],
                );
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
            catch (Throwable) {
                $this->addFlash('danger', 'The provider could not be created.');
            }
        }

        return $this->render('modules/admin/feature_catalog/provider/form.html.twig', [
            'feature' => $feature,
            'provider' => null,
            'form' => $form,
            'page_title' => 'Create provider',
        ],);
    }

    /**
     * Updates the mutable properties of an existing provider.
     */
    #[AdminRoute(path: '/{providerId}/edit', name: 'edit', options: ['methods' => ['GET', 'POST']])]
    public function edit(string $featureId, string $providerId, Request $request,): Response {

        $feature = $this->getFeature($featureId);
        $provider = $this->getFeatureProvider($feature, $providerId);

        $form = $this->createForm(
            FeatureProviderFormType::class,
            [
                'code' => $provider->getCode(),
                'name' => $provider->getName(),
                'providerType' => $provider->getProviderType(),
                'platformCode' => $provider->getPlatformCode(),
                'supportLevel' => $provider->getSupportLevel(),
                'description' => $provider->getDescription() ?? '',
                'frameworkName' => $provider->getFrameworkName() ?? '',
                'toolchainName' => $provider->getToolchainName() ?? '',
                'versionConstraint' => $provider->getVersionConstraint() ?? '',
                'metadataJson' => $this->encodeMetadata($provider->getMetadata()),
                'isEnabled' => $provider->isEnabled(),
            ],
            [
                'is_edit' => true,
            ],
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->managementService->update($provider, $form->getData());

                $this->addFlash('success', 'The provider has been updated.');

                return $this->redirectToRoute(
                    'admin_dashboard_feature_provider_index',
                    ['featureId' => $featureId],
                );
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
            catch (Throwable) {
                $this->addFlash('danger', 'The provider could not be updated.');
            }
        }

        return $this->render('modules/admin/feature_catalog/provider/form.html.twig', [
            'feature' => $feature,
            'provider' => $provider,
            'form' => $form,
            'page_title' => 'Edit provider',
        ],);
    }

    /**
     * Deletes a provider after validating its CSRF token.
     */
    #[AdminRoute(path: '/{providerId}/delete', name: 'delete', options: ['methods' => ['POST']])]
    public function delete(string $featureId, string $providerId, Request $request,): Response {

        $feature = $this->getFeature($featureId);
        $provider = $this->getFeatureProvider($feature, $providerId);

        if (!$this->isCsrfTokenValid('delete_feature_provider_' . $provider->getId(), $request->getPayload()->getString('_token'),)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $this->managementService->delete($provider);
            $this->addFlash('success', 'The provider has been deleted.');
        }
        catch (Throwable) {
            $this->addFlash('danger', 'The provider could not be deleted.');
        }

        return $this->redirectToRoute(
            'admin_dashboard_feature_provider_index',
            ['featureId' => $featureId],
        );
    }

    /**
     * Retrieves a feature definition or raises a 404 response.
     */
    private function getFeature(string $featureId): FeatureDefinition
    {
        $feature = $this->featureRepository->findById($featureId);

        if ($feature === null) {
            throw $this->createNotFoundException('Feature definition not found.');
        }

        return $feature;
    }

    /**
     * Retrieves a provider and verifies that it belongs to the requested feature.
     */
    private function getFeatureProvider(FeatureDefinition $feature, string $providerId,): FeatureProvider {

        $provider = $this->providerRepository->findById($providerId);

        if ($provider === null || $provider->getFeatureDefinition()->getId() !== $feature->getId()) {
            throw $this->createNotFoundException('Feature provider not found.');
        }

        return $provider;
    }

    /**
     * Formats provider metadata as readable JSON for the edit form.
     *
     * @param array<string, mixed> $metadata Provider metadata.
     * @throws \JsonException
     */
    private function encodeMetadata(array $metadata): string
    {
        return json_encode((object) $metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,);
    }
}
