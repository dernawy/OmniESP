<?php

declare(strict_types=1);

namespace App\Modules\Build\Presentation\Controller;

use App\Modules\Build\Domain\Entity\BuildJob;
use App\Modules\Build\Domain\Repository\BuildJobRepositoryInterface;
use App\Modules\User\Domain\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/{_locale<%app.supported_locales%>}/build-monitor', name: 'app_build_monitor_')]
final class BuildMonitorController extends AbstractController
{
    public function __construct(private readonly BuildJobRepositoryInterface $buildJobs)
    {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Authentication is required.');
        }

        $byId = [];
        foreach (array_merge($this->buildJobs->findActiveBySubmitter($user->getId()), $this->buildJobs->findRecentBySubmitter($user->getId())) as $job) {
            $byId[$job->getId()] = $job;
        }
        uasort($byId, static fn (BuildJob $left, BuildJob $right): int => $right->getCreatedAt() <=> $left->getCreatedAt());
        return $this->json([
            'jobs' => array_map($this->serialize(...), array_slice(array_values($byId), 0, 30)),
        ], Response::HTTP_OK, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    #[Route('/{jobId}', name: 'job', methods: ['GET'])]
    public function job(string $jobId): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('Authentication is required.');
        }

        $job = $this->buildJobs->findById($jobId);
        if (!$job instanceof BuildJob || $job->getSubmittedByUserId() !== $user->getId()) {
            throw $this->createNotFoundException('Build job not found.');
        }

        return $this->json($this->serialize($job), Response::HTTP_OK, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array<string, mixed> */
    private function serialize(BuildJob $job): array
    {
        return [
            'id' => $job->getId(), 'projectId' => $job->getProjectId(),
            'firmwareId' => $job->getFirmwareId(), 'status' => $job->getStatus()->value,
            'progress' => $job->getProgress(), 'stage' => $job->getStage(),
            'output' => $job->getMonitorOutput(), 'failure' => $job->getFailureMessage(),
            'environment' => $job->getTarget()->environment,
            'createdAt' => $job->getCreatedAt()->format(DATE_ATOM),
            'finishedAt' => $job->getFinishedAt()?->format(DATE_ATOM),
        ];
    }
}
