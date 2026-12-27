<?php

declare(strict_types=1);

namespace App\Modules\Admin\Presentation\Controller;

use App\Modules\Device\Domain\Repository\DeviceRepositoryInterface;
use App\Modules\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Modules\ProjectConfiguration\Application\Service\ProjectCommunicationConnectionManagementService;
use App\Modules\ProjectConfiguration\Domain\Enum\UartParity;
use App\Modules\ProjectConfiguration\Domain\Repository\ProjectCommunicationConnectionRepositoryInterface;
use DomainException;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Manages project-level device communication connections.
 *
 * All routes are registered inside the EasyAdmin dashboard.
 * Business rules and hardware pin validation remain delegated to
 * ProjectCommunicationConnectionManagementService.
 */
#[IsGranted('ROLE_ADMIN')]
#[AdminRoute(path: '/communications', name: 'communications')]
final class ProjectCommunicationAdminController extends AbstractController
{
    private const PAGE_SIZE = 50;

    public function __construct(
        private readonly ProjectRepositoryInterface $projectRepository,
        private readonly DeviceRepositoryInterface $deviceRepository,
        private readonly ProjectCommunicationConnectionRepositoryInterface $connectionRepository,
        private readonly ProjectCommunicationConnectionManagementService $connectionManagementService,
    ) {
    }

    /**
     * Displays projects for which communication connections can be managed.
     */
    #[AdminRoute(path: '', name: 'index', options: ['methods' => ['GET']])]
    public function index(): Response
    {
        return $this->render('modules/admin/communication/index.html.twig', [
            'projects' => $this->projectRepository->findAllOrderedByUpdatedAt(self::PAGE_SIZE),
            'page_size' => self::PAGE_SIZE,
        ]);
    }

    /**
     * Displays the devices and communication connections of a project.
     */
    #[AdminRoute(
        path: '/projects/{projectId}',
        name: 'project',
        options: [
            'methods' => ['GET'],
            'requirements' => ['projectId' => '[0-9a-fA-F-]{36}'],
        ],
    )]
    public function project(string $projectId): Response
    {
        $project = $this->projectRepository->findById($projectId);

        if ($project === null) {
            throw $this->createNotFoundException('Project not found.');
        }

        return $this->render('modules/admin/communication/project.html.twig', [
            'project' => $project,
            'devices' => $this->deviceRepository->findByProject($projectId),
            'active_devices' => $this->deviceRepository->findActiveByProject($projectId),
            'connections' => $this->connectionRepository->findByProject($projectId),
            'parity_options' => UartParity::cases(),
        ]);
    }

    /**
     * Creates a full-duplex UART connection between two project devices.
     */
    #[AdminRoute(
        path: '/projects/{projectId}/create',
        name: 'create',
        options: [
            'methods' => ['POST'],
            'requirements' => ['projectId' => '[0-9a-fA-F-]{36}'],
        ],
    )]
    public function create(string $projectId, Request $request): RedirectResponse
    {
        $this->validateActionToken($request, 'create', $projectId);

        $sourceDeviceId = $request->request->get('source_device_id');
        $targetDeviceId = $request->request->get('target_device_id');

        $sourceTxPin = $request->request->get('source_tx_pin');
        $sourceRxPin = $request->request->get('source_rx_pin');
        $targetTxPin = $request->request->get('target_tx_pin');
        $targetRxPin = $request->request->get('target_rx_pin');

        $baudRate = $this->readInteger($request, 'baud_rate', 2_000_000);
        $dataBits = $this->readInteger($request, 'data_bits', 8);
        $stopBits = $this->readInteger($request, 'stop_bits', 1);

        $parityValue = $request->request->get('parity', UartParity::NONE->value);

        if (
            !is_string($sourceDeviceId)
            || !is_string($targetDeviceId)
            || !is_string($sourceTxPin)
            || !is_string($sourceRxPin)
            || !is_string($targetTxPin)
            || !is_string($targetRxPin)
            || !is_string($parityValue)
            || $baudRate === null
            || $dataBits === null
            || $stopBits === null
        ) {
            return $this->handleFailure($projectId, 'Invalid UART connection data.');
        }

        $parity = UartParity::tryFrom($parityValue);

        if ($parity === null) {
            return $this->handleFailure($projectId, 'Invalid UART parity selection.');
        }

        try {
            $this->connectionManagementService->createUartConnection(
                projectId: $projectId,
                sourceDeviceId: $sourceDeviceId,
                targetDeviceId: $targetDeviceId,
                sourceTxPin: $sourceTxPin,
                sourceRxPin: $sourceRxPin,
                targetTxPin: $targetTxPin,
                targetRxPin: $targetRxPin,
                baudRate: $baudRate,
                dataBits: $dataBits,
                parity: $parity,
                stopBits: $stopBits,
            );
        } catch (DomainException | InvalidArgumentException $exception) {
            return $this->handleFailure(
                $projectId,
                'UART connection rejected: ' . $exception->getMessage(),
            );
        }

        $this->addFlash('success', 'The UART communication connection was created successfully.');

        return $this->redirectToProject($projectId);
    }

    /**
     * Updates an existing UART connection.
     */
    #[AdminRoute(
        path: '/projects/{projectId}/{connectionId}/update',
        name: 'update',
        options: [
            'methods' => ['POST'],
            'requirements' => [
                'projectId' => '[0-9a-fA-F-]{36}',
                'connectionId' => '[0-9a-fA-F-]{36}',
            ],
        ],
    )]
    public function update(
        string $projectId,
        string $connectionId,
        Request $request,
    ): RedirectResponse {
        $this->validateActionToken($request, 'update', $connectionId);

        $sourceTxPin = $request->request->get('source_tx_pin');
        $sourceRxPin = $request->request->get('source_rx_pin');
        $targetTxPin = $request->request->get('target_tx_pin');
        $targetRxPin = $request->request->get('target_rx_pin');

        $baudRate = $this->readInteger($request, 'baud_rate', 2_000_000);
        $dataBits = $this->readInteger($request, 'data_bits', 8);
        $stopBits = $this->readInteger($request, 'stop_bits', 1);

        $parityValue = $request->request->get('parity', UartParity::NONE->value);

        if (
            !is_string($sourceTxPin)
            || !is_string($sourceRxPin)
            || !is_string($targetTxPin)
            || !is_string($targetRxPin)
            || !is_string($parityValue)
            || $baudRate === null
            || $dataBits === null
            || $stopBits === null
        ) {
            return $this->handleFailure($projectId, 'Invalid UART configuration data.');
        }

        $parity = UartParity::tryFrom($parityValue);

        if ($parity === null) {
            return $this->handleFailure($projectId, 'Invalid UART parity selection.');
        }

        try {
            $this->connectionManagementService->updateUartConnection(
                projectId: $projectId,
                connectionId: $connectionId,
                sourceTxPin: $sourceTxPin,
                sourceRxPin: $sourceRxPin,
                targetTxPin: $targetTxPin,
                targetRxPin: $targetRxPin,
                baudRate: $baudRate,
                dataBits: $dataBits,
                parity: $parity,
                stopBits: $stopBits,
            );
        } catch (DomainException | InvalidArgumentException $exception) {
            return $this->handleFailure(
                $projectId,
                'UART connection update rejected: ' . $exception->getMessage(),
            );
        }

        $this->addFlash('success', 'The UART communication connection was updated successfully.');

        return $this->redirectToProject($projectId);
    }

    /**
     * Activates a connection after the application service revalidates it.
     */
    #[AdminRoute(
        path: '/projects/{projectId}/{connectionId}/activate',
        name: 'activate',
        options: [
            'methods' => ['POST'],
            'requirements' => [
                'projectId' => '[0-9a-fA-F-]{36}',
                'connectionId' => '[0-9a-fA-F-]{36}',
            ],
        ],
    )]
    public function activate(
        string $projectId,
        string $connectionId,
        Request $request,
    ): RedirectResponse {
        return $this->executeConnectionAction(
            $projectId,
            $connectionId,
            'activate',
            $request,
            fn () => $this->connectionManagementService->activateConnection($projectId, $connectionId),
            'The communication connection was activated successfully.',
            'The communication connection could not be activated.',
        );
    }

    /**
     * Deactivates a connection.
     */
    #[AdminRoute(
        path: '/projects/{projectId}/{connectionId}/deactivate',
        name: 'deactivate',
        options: [
            'methods' => ['POST'],
            'requirements' => [
                'projectId' => '[0-9a-fA-F-]{36}',
                'connectionId' => '[0-9a-fA-F-]{36}',
            ],
        ],
    )]
    public function deactivate(
        string $projectId,
        string $connectionId,
        Request $request,
    ): RedirectResponse {
        return $this->executeConnectionAction(
            $projectId,
            $connectionId,
            'deactivate',
            $request,
            fn () => $this->connectionManagementService->deactivateConnection($projectId, $connectionId),
            'The communication connection was deactivated successfully.',
            'The communication connection could not be deactivated.',
        );
    }

    /**
     * Removes a communication connection.
     */
    #[AdminRoute(
        path: '/projects/{projectId}/{connectionId}/remove',
        name: 'remove',
        options: [
            'methods' => ['POST'],
            'requirements' => [
                'projectId' => '[0-9a-fA-F-]{36}',
                'connectionId' => '[0-9a-fA-F-]{36}',
            ],
        ],
    )]
    public function remove(
        string $projectId,
        string $connectionId,
        Request $request,
    ): RedirectResponse {
        return $this->executeConnectionAction(
            $projectId,
            $connectionId,
            'remove',
            $request,
            fn () => $this->connectionManagementService->removeConnection($projectId, $connectionId),
            'The communication connection was removed successfully.',
            'The communication connection could not be removed.',
        );
    }

    private function executeConnectionAction(
        string $projectId,
        string $connectionId,
        string $action,
        Request $request,
        callable $operation,
        string $successMessage,
        string $failureMessage,
    ): RedirectResponse {
        $this->validateActionToken($request, $action, $connectionId);

        try {
            $operation();
        } catch (DomainException | InvalidArgumentException $exception) {
            return $this->handleFailure(
                $projectId,
                $failureMessage . ' Reason: ' . $exception->getMessage(),
            );
        }

        $this->addFlash('success', $successMessage);

        return $this->redirectToProject($projectId);
    }

    private function validateActionToken(
        Request $request,
        string $action,
        string $resourceId,
    ): void {
        $token = $request->request->get('_token');
        $tokenId = sprintf('communication_%s_%s', $action, $resourceId);

        if (!is_string($token) || !$this->isCsrfTokenValid($tokenId, $token)) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }

    private function readInteger(
        Request $request,
        string $field,
        int $default,
    ): ?int {
        $value = $request->request->get($field, (string) $default);

        if (!is_string($value) && !is_int($value)) {
            return null;
        }

        $validated = filter_var($value, FILTER_VALIDATE_INT);

        return $validated === false ? null : $validated;
    }

    private function handleFailure(
        string $projectId,
        string $message,
    ): RedirectResponse {
        $this->addFlash('danger', $message);

        return $this->redirectToProject($projectId);
    }

    private function redirectToProject(string $projectId): RedirectResponse
    {
        return $this->redirectToRoute(
            'admin_dashboard_communications_project',
            ['projectId' => $projectId],
        );
    }
}
