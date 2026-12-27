<?php

declare(strict_types=1);

namespace App\Modules\Project\Presentation\Controller;

use App\Modules\Device\Application\Service\DeviceManagementService;
use App\Modules\Project\Application\Service\ProjectAccessAuthorizationService;
use App\Modules\ProjectConfiguration\Application\Service\ProjectConfigurationWizardService;
use App\Modules\User\Domain\Entity\User;
use DomainException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/{_locale<%app.supported_locales%>}/projects/{projectId}/configurations/{configurationId}/devices')]
final class ProjectFeatureDeviceController extends AbstractController
{
    public function __construct(private readonly ProjectAccessAuthorizationService $projectAuthorization, private readonly ProjectConfigurationWizardService $configurationWizard, private readonly DeviceManagementService $deviceManagement,) {
    }

    #[Route('', name: 'app_project_feature_devices', methods: ['GET', 'POST'])]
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

        $devices = $this->deviceManagement->listActiveByProject($projectId);
        $error = null;

        if ($request->isMethod('POST')) {

            if (!$this->isCsrfTokenValid('assign_feature_device_' . $configurationId, (string) $request->request->get('_token', ''))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            $deviceId = (string) $request->request->get('device_id', '');

            $deviceBelongsToProject = false;

            foreach ($devices as $device) {

                if ($device->getId() === $deviceId) {
                    $deviceBelongsToProject = true;
                    break;
                }
            }

            if (!$deviceBelongsToProject) {
                $error = 'Select an active device belonging to this project.';
            }
            else
            {

                try {

                    $this->configurationWizard->assignDevice($configurationId, $deviceId);

                    $this->addFlash('success', 'Device assigned to the feature successfully.');

                    return $this->redirectToRoute(
                        'app_project_feature_devices',
                        [
                            '_locale' => $_locale,
                            'projectId' => $projectId,
                            'configurationId' => $configurationId,
                        ]
                    );
                }
                catch (DomainException | InvalidArgumentException $exception) {
                    $error = $exception->getMessage();
                }
            }
        }

        return $this->render('project_workspace/feature_devices.html.twig', [
            'projectId' => $projectId,
            'configuration' => $configuration,
            'devices' => $devices,
            'error' => $error,
            'locale' => $_locale,
        ], new Response(status: $error !== null ? 422 : 200));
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
