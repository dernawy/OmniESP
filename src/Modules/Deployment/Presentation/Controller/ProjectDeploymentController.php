<?php


declare(strict_types=1);

namespace App\Modules\Deployment\Presentation\Controller;

use App\Modules\Build\Domain\Enum\BuildStatus;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\Deployment\Application\Service\DeploymentSubmissionService;
use App\Modules\Deployment\Domain\Enum\DeploymentStatus;
use App\Modules\Deployment\Domain\Enum\DeploymentStrategy;
use App\Modules\Deployment\Domain\Repository\DeploymentJobRepositoryInterface;
use App\Modules\Firmware\Domain\Entity\Firmware;
use App\Modules\Firmware\Domain\Repository\FirmwareRepositoryInterface;
use App\Modules\Project\Application\Service\ProjectAccessAuthorizationService;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\User\Domain\Entity\User;
use DomainException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;
use ValueError;

#[Route('/{_locale<%app.supported_locales%>}/projects/{projectId}/firmware/{firmwareId}/deployments', name: 'app_project_deployment_',)]
final class ProjectDeploymentController extends AbstractController
{
    public function __construct(private readonly ProjectRepositoryInterface $projectRepository, private readonly ProjectAccessAuthorizationService $projectAuthorization, private readonly FirmwareRepositoryInterface $firmwareRepository, private readonly BuildJobRepositoryInterface $buildJobRepository, private readonly DeploymentJobRepositoryInterface $deploymentRepository, private readonly DeploymentSubmissionService $deploymentSubmission,) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(string $_locale, string $projectId, string $firmwareId,): Response {

        $project = $this->getProject($projectId, false);
        $firmware = $this->getProjectFirmware($firmwareId, $projectId);

        $availableBuilds = $this->buildJobRepository->findSuccessfulByProjectAndFirmware($projectId, $firmwareId, 100,);

        $deploymentHistory = $this->deploymentRepository->findByProjectAndFirmware($projectId, $firmwareId, 100,);

        return $this->render('deployment/project_firmware.html.twig', [
            'locale' => $_locale,
            'project' => $project,
            'firmware' => $firmware,
            'availableBuilds' => $availableBuilds,
            'deploymentHistory' => $deploymentHistory,
            'strategies' => DeploymentStrategy::cases(),
            'canDeploy' => $this->canEditProject($projectId),
        ]);
    }

    #[Route('/submit', name: 'submit', methods: ['POST'])]
    public function submit(Request $request, string $_locale, string $projectId, string $firmwareId,): Response {
        $this->getProject($projectId, true);
        $firmware = $this->getProjectFirmware($firmwareId, $projectId);

        if (!$this->isCsrfTokenValid('submit_deployment_' . $firmwareId, (string) $request->request->get('_token'),)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $buildJobId = trim((string) $request->request->get('build_job_id'),);

            $strategy = DeploymentStrategy::from((string) $request->request->get('strategy'),);

            $successfulBuilds = $this->buildRepository->findByStatus(BuildStatus::SUCCEEDED, 100,);

            $matchingBuild = null;

            foreach ($successfulBuilds as $build) {
                if ($build->getId() === $buildJobId && $build->getProjectId() === $projectId && $build->getFirmwareId() === $firmwareId) {
                    $matchingBuild = $build;
                    break;
                }
            }

            if ($matchingBuild === null) {
                throw new DomainException('The selected build does not exist, does not belong to this firmware, or has not succeeded.',);
            }

            $deployment = $this->deploymentSubmission->submit($projectId, $firmware->getDeviceId(), $firmwareId, $matchingBuild->getId(), $strategy,);

            $this->addFlash('success', sprintf('Deployment job "%s" was submitted.', $deployment->getId(),),);
        }
        catch (DomainException | InvalidArgumentException | ValueError $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        catch (Throwable) {
            $this->addFlash('error', 'The deployment request failed unexpectedly. Check the application logs.',);
        }

        return $this->redirectToRoute('app_project_deployment_index', [
            '_locale' => $_locale,
            'projectId' => $projectId,
            'firmwareId' => $firmwareId,
        ]);
    }

    private function getProject(string $projectId, bool $requireEdit): Project
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Authentication is required.',);
        }

        if ($requireEdit) {
            $this->projectAuthorization->assertCanEdit($projectId, $user->getId(),);
        }
        else
        {
            $this->projectAuthorization->assertCanView($projectId, $user->getId(),);
        }

        $project = $this->projectRepository->findById($projectId);

        if (!$project instanceof Project) {
            throw $this->createNotFoundException('Project not found.');
        }

        return $project;
    }

    private function getProjectFirmware(string $firmwareId, string $projectId,): Firmware {

        $firmware = $this->firmwareRepository->findById($firmwareId);

        if (!$firmware instanceof Firmware || $firmware->getProjectId() !== $projectId) {
            throw $this->createNotFoundException('Firmware not found.');
        }

        return $firmware;
    }

    private function canEditProject(string $projectId): bool
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return false;
        }

        try {

            $this->projectAuthorization->assertCanEdit($projectId, $user->getId(),);

            return true;
        }
        catch (DomainException) {
            return false;
        }
    }
}
