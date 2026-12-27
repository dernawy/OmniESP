<?php

declare(strict_types=1);

namespace App\Modules\Project\Presentation\Controller;

use App\Modules\FeatureCatalog\Domain\Repository\FeatureDefinitionRepositoryInterface;
use App\Modules\Project\Application\Service\ProjectAccessAuthorizationService;
use App\Modules\Project\Application\Service\ProjectCreationService;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\Project\Domain\ValueObject\ProjectDescription;
use App\Modules\Project\Domain\ValueObject\ProjectMetadata;
use App\Modules\Project\Domain\ValueObject\ProjectName;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationWizardService;
use App\Modules\ProjectType\Application\Service\ProjectTypeManagementService;
use App\Modules\ProjectType\Domain\ValueObject\ProjectTypeCode;
use App\Modules\User\Domain\Entity\User;
use DomainException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Modules\Library\Application\Service\ProjectLibrarySelectionService;
use App\Modules\Library\Domain\Repository\UserLibraryRepositoryInterface;
use App\Modules\Library\Domain\Repository\UserLibraryVersionRepositoryInterface;

#[Route('/{_locale<%app.supported_locales%>}/projects')]
final class ProjectWorkspaceController extends AbstractController
{
    public function __construct(
        private readonly ProjectRepositoryInterface $projectRepository,
        private readonly ProjectCreationService $projectCreationService,
        private readonly ProjectTypeManagementService $projectTypeManagementService,
        private readonly ProjectAccessAuthorizationService $projectAuthorization,
        private readonly ProjectConfigurationWizardService $configurationWizard,
        private readonly FeatureDefinitionRepositoryInterface $featureRepository,
        private readonly ProjectLibrarySelectionService $projectLibrarySelectionService,
        private readonly UserLibraryRepositoryInterface $libraryRepository,
        private readonly UserLibraryVersionRepositoryInterface $libraryVersionRepository,
    ) {
    }

    #[Route('', name: 'app_project_index', methods: ['GET'])]
    public function index(string $_locale): Response
    {
        $user = $this->requireUser();

        return $this->render('project_workspace/index.html.twig', [
            'projects' => $this->projectRepository->findByOwnerId($user->getId()),
            'projectCount' => $this->projectRepository->countByOwnerId($user->getId()),
            'locale' => $_locale,
        ]);
    }

    #[Route('/new', name: 'app_project_new', methods: ['GET', 'POST'])]
    public function new(Request $request, string $_locale): Response
    {
        $user = $this->requireUser();
        $projectTypes = $this->projectTypeManagementService->listSelectable();
        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('create_project', (string) $request->request->get('_token', ''))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            try {

                $name = new ProjectName((string) $request->request->get('name', ''));

                $description = new ProjectDescription($request->request->get('description') !== null ? (string) $request->request->get('description') : null);

                $typeCode = new ProjectTypeCode((string) $request->request->get('type_code', ''));

                $projectType = $this->projectTypeManagementService->getByCode($typeCode);

                if ($projectType === null || !$projectType->isSelectable()) {
                    throw new DomainException('The selected project type is not available.');
                }

                $project = $this->projectCreationService->create($user->getId(), (string) $name, $description->value(), $typeCode->getValue(), (new ProjectMetadata())->toArray());

                $this->addFlash('success', 'Project created successfully.');

                return $this->redirectToRoute('app_project_show', [
                    '_locale' => $_locale,
                    'projectId' => $project->getId(),
                ]);
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('project_workspace/new.html.twig', [
            'projectTypes' => $projectTypes,
            'error' => $error,
            'locale' => $_locale,
            'submittedName' => (string) $request->request->get('name', ''),
            'submittedDescription' => (string) $request->request->get('description', ''),
            'submittedTypeCode' => (string) $request->request->get('type_code', ''),
            'projectLimitReached' => $this->projectRepository->countByOwnerId($user->getId()) >= 2,
        ], new Response(status: $error !== null ? 422 : 200));
    }

    #[Route('/{projectId}', name: 'app_project_show', requirements: ['projectId' => '[0-9a-fA-F-]{36}'], methods: ['GET'],)]
    public function show(string $projectId, string $_locale): Response
    {
        $user = $this->requireUser();

        try {
            $this->projectAuthorization->assertCanView(
                $projectId,
                $user->getId(),
            );
        } catch (DomainException) {
            throw $this->createNotFoundException('Project not found.');
        }

        $project = $this->projectRepository->findById($projectId);

        if ($project === null) {
            throw $this->createNotFoundException('Project not found.');
        }

        $state = $this->configurationWizard->getState($projectId);

        $selectedFeatures = [];

        foreach ($state->getConfigurations() as $configuration) {
            $feature = $this->featureRepository->findById(
                $configuration->getFeatureDefinitionId(),
            );

            $selectedFeatures[] = [
                'configuration' => $configuration,
                'feature' => $feature,
            ];
        }

        $availableFeatures = array_values(array_filter(
            $this->featureRepository->findAllOrdered(),
            static fn ($feature): bool => $feature->isSelectable(),
        ));

        $canEdit = true;

        try {
            $this->projectAuthorization->assertCanEdit(
                $projectId,
                $user->getId(),
            );
        } catch (DomainException) {
            $canEdit = false;
        }

        /*
         * Resolve the exact library versions currently selected
         * for this project.
         */
        $librarySelections = $this->projectLibrarySelectionService
            ->listForProject($projectId, $user->getId());

        $selectedLibrarySelections = [];
        $selectedVersionIds = [];

        foreach ($librarySelections as $selection) {
            $library = $this->libraryRepository->findById(
                $selection->getLibraryId(),
            );

            $version = $this->libraryVersionRepository->findByIdAndLibraryId(
                $selection->getVersionId(),
                $selection->getLibraryId(),
            );

            $selectedVersionIds[$selection->getLibraryId()] =
                $selection->getVersionId();

            $selectedLibrarySelections[] = [
                'selection' => $selection,
                'library' => $library,
                'version' => $version,
            ];
        }

        /*
         * Only show the current user's active libraries and
         * versions that have successfully passed validation.
         */
        $availableLibraries = [];

        if ($canEdit) {
            $libraries = $this->libraryRepository->findActiveByOwnerId(
                $user->getId(),
            );

            foreach ($libraries as $library) {
                $availableLibraries[] = [
                    'library' => $library,
                    'versions' => $this->libraryVersionRepository
                        ->findAvailableByLibraryId($library->getId()),
                    'selectedVersionId' => $selectedVersionIds[$library->getId()] ?? null,
                ];
            }
        }

        return $this->render('project_workspace/show.html.twig', [
            'project' => $project,
            'configurationState' => $state,
            'selectedFeatures' => $selectedFeatures,
            'availableFeatures' => $availableFeatures,
            'canEdit' => $canEdit,
            'locale' => $_locale,
            'selectedLibrarySelections' => $selectedLibrarySelections,
            'availableLibraries' => $availableLibraries,
        ]);
    }

    #[Route('/{projectId}/features', name: 'app_project_feature_add', requirements: ['projectId' => '[0-9a-fA-F-]{36}'], methods: ['POST'])]
    public function addFeature(Request $request, string $projectId, string $_locale): Response {

        $user = $this->requireUser();

        $this->assertCanEditProject($projectId, $user);

        if (!$this->isCsrfTokenValid('add_project_feature_' . $projectId, (string) $request->request->get('_token', ''))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {

            $featureId = (string) $request->request->get('feature_id', '');

            $this->configurationWizard->selectFeature($projectId, $featureId);

            $this->addFlash('success', 'Feature added to the project.');
        }
        catch (DomainException | InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_project_show', [
            '_locale' => $_locale,
            'projectId' => $projectId,
        ]);
    }

    #[Route('/{projectId}/features/{configurationId}/remove', name: 'app_project_feature_remove', requirements: ['projectId' => '[0-9a-fA-F-]{36}', 'configurationId' => '[0-9a-fA-F-]{36}',], methods: ['POST'])]
    public function removeFeature(Request $request, string $projectId, string $configurationId, string $_locale): Response {

        $user = $this->requireUser();

        $this->assertCanEditProject($projectId, $user);

        if (!$this->isCsrfTokenValid('remove_project_feature_' . $configurationId, (string) $request->request->get('_token', ''))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {

            $this->configurationWizard->removeFeature($projectId, $configurationId);

            $this->addFlash('success', 'Feature removed from the project.');
        }
        catch (DomainException | InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_project_show', [
            '_locale' => $_locale,
            'projectId' => $projectId,
        ]);
    }

    #[Route('/{projectId}/validate', name: 'app_project_configuration_validate', requirements: ['projectId' => '[0-9a-fA-F-]{36}'], methods: ['POST'])]
    public function validateConfiguration(Request $request, string $projectId, string $_locale): Response {

        $user = $this->requireUser();

        $this->assertCanEditProject($projectId, $user);

        if (!$this->isCsrfTokenValid('validate_project_configuration_' . $projectId, (string) $request->request->get('_token', ''))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $state = $this->configurationWizard->validateProject($projectId);

            if ($state->isValid()) {
                $this->addFlash('success', 'Project configuration validation completed successfully.');
            }
            else
            {
                $this->addFlash('error', 'The project configuration contains validation issues.');
            }
        }
        catch (DomainException | InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_project_show', [
            '_locale' => $_locale,
            'projectId' => $projectId,
        ]);
    }

    #[Route('/{projectId}/libraries/select', name: 'app_project_library_select', requirements: ['projectId' => '[0-9a-fA-F-]{36}'], methods: ['POST'],)]
    public function selectLibrary(Request $request, string $projectId, string $_locale,): Response {

        $user = $this->requireUser();

        $this->assertCanEditProject($projectId, $user);

        if (!$this->isCsrfTokenValid('select_project_library_' . $projectId, (string) $request->request->get('_token', ''),)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {

            $libraryId = (string) $request->request->get('library_id', '');
            $versionId = (string) $request->request->get('version_id', '');

            $this->projectLibrarySelectionService->selectVersion($projectId, $user->getId(), $libraryId, $versionId,);

            $this->addFlash('success', 'Library version selected for this project.',);
        }
        catch (DomainException | InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_project_show', [
            '_locale' => $_locale,
            'projectId' => $projectId,
        ]);
    }

    #[Route('/{projectId}/libraries/{libraryId}/remove', name: 'app_project_library_remove', requirements: ['projectId' => '[0-9a-fA-F-]{36}', 'libraryId' => '[0-9a-fA-F-]{36}',], methods: ['POST'],)]
    public function removeLibrary(Request $request, string $projectId, string $libraryId, string $_locale,): Response {

        $user = $this->requireUser();

        $this->assertCanEditProject($projectId, $user);

        if (!$this->isCsrfTokenValid('remove_project_library_' . $projectId . '_' . $libraryId, (string) $request->request->get('_token', ''),)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {

            $this->projectLibrarySelectionService->removeLibrary($projectId, $user->getId(), $libraryId,);

            $this->addFlash('success', 'Library removed from the project.',);
        }
        catch (DomainException | InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_project_show', [
            '_locale' => $_locale,
            'projectId' => $projectId,
        ]);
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
