<?php

declare(strict_types=1);

namespace App\Modules\Project\Presentation\Controller;

use App\Modules\Project\Application\Service\ProjectAccessAuthorizationService;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationWizardService;
use App\Modules\User\Domain\Entity\User;
use DomainException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(
    '/{_locale<%app.supported_locales%>}/projects/{projectId}/configurations/{configurationId}'
)]
final class ProjectFeatureConfigurationLifecycleController extends AbstractController
{
    public function __construct(
        private readonly ProjectAccessAuthorizationService $projectAuthorization,
        private readonly ProjectConfigurationWizardService $configurationWizard,
    ) {
    }

    #[Route(
        '/ready',
        name: 'app_project_feature_configuration_ready',
        methods: ['POST']
    )]
    public function markReady(
        Request $request,
        string $projectId,
        string $configurationId,
        string $_locale
    ): Response {
        $user = $this->requireUser();
        $this->assertCanEditProject($projectId, $user);
        $this->assertConfigurationBelongsToProject(
            $projectId,
            $configurationId
        );

        if (!$this->isCsrfTokenValid(
            'mark_configuration_ready_' . $configurationId,
            (string) $request->request->get('_token', '')
        )) {
            throw $this->createAccessDeniedException(
                'Invalid CSRF token.'
            );
        }

        try {
            $this->configurationWizard->markConfigurationReady(
                $configurationId
            );

            $this->addFlash(
                'success',
                'Feature configuration marked as ready.'
            );
        } catch (DomainException | InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_project_show', [
            '_locale' => $_locale,
            'projectId' => $projectId,
        ]);
    }

    #[Route(
        '/reopen',
        name: 'app_project_feature_configuration_reopen',
        methods: ['POST']
    )]
    public function reopen(
        Request $request,
        string $projectId,
        string $configurationId,
        string $_locale
    ): Response {
        $user = $this->requireUser();
        $this->assertCanEditProject($projectId, $user);
        $this->assertConfigurationBelongsToProject(
            $projectId,
            $configurationId
        );

        if (!$this->isCsrfTokenValid(
            'reopen_configuration_' . $configurationId,
            (string) $request->request->get('_token', '')
        )) {
            throw $this->createAccessDeniedException(
                'Invalid CSRF token.'
            );
        }

        try {
            $this->configurationWizard->reopenConfiguration(
                $configurationId
            );

            $this->addFlash(
                'success',
                'Feature configuration reopened for editing.'
            );
        } catch (DomainException | InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_project_show', [
            '_locale' => $_locale,
            'projectId' => $projectId,
        ]);
    }

    private function assertConfigurationBelongsToProject(
        string $projectId,
        string $configurationId
    ): void {
        $state = $this->configurationWizard->getState($projectId);

        foreach ($state->getConfigurations() as $configuration) {
            if ($configuration->getId() === $configurationId) {
                return;
            }
        }

        throw $this->createNotFoundException(
            'Feature configuration not found.'
        );
    }

    private function requireUser(): User
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException(
                'Authentication is required.'
            );
        }

        return $user;
    }

    private function assertCanEditProject(
        string $projectId,
        User $user
    ): void {
        try {
            $this->projectAuthorization->assertCanEdit(
                $projectId,
                $user->getId()
            );
        } catch (DomainException) {
            throw $this->createNotFoundException('Project not found.');
        }
    }
}
