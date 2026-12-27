<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use App\Modules\Hardware\Application\DTO\HardwareComponentConnectionAdminData;
use App\Modules\Hardware\Application\Service\Admin\HardwareComponentConnectionAdminService;
use App\Modules\Hardware\Domain\Entity\HardwareComponentConnection;
use App\Modules\Hardware\Presentation\Form\Admin\HardwareComponentConnectionAdminType;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Provides administration endpoints for hardware component connections.
 *
 * All routes are restricted to users with ROLE_ADMIN.
 * The controller delegates connection operations to the application
 * service and does not contain domain or persistence logic.
 */
#[Route('/admin/hardware/component-connections', name: 'admin_hardware_component_connection_')]
#[IsGranted('ROLE_ADMIN')]
final class HardwareComponentConnectionAdminController extends AbstractController
{
    public function __construct(private readonly HardwareComponentConnectionAdminService $connectionService,) {
    }

    /**
     * Displays all hardware component connections.
     *
     * Both active and inactive connections are displayed so administrators
     * can inspect and manage the complete hardware connection catalog.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('modules/admin/hardware/component_connection/index.html.twig', [
            'connections' => $this->connectionService->findAll(),
        ]);
    }

    /**
     * Creates a component-to-model connection.
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = new HardwareComponentConnectionAdminData();

        $form = $this->createForm(HardwareComponentConnectionAdminType::class, $data);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $created = $this->connectionService->create($data);

                $this->addFlash('success', 'Hardware component connection created successfully.');

                return $this->redirectToRoute('admin_hardware_component_connection_edit', ['id' => $created->getId()]);
            }
            catch (DomainException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/component_connection/form.html.twig', [
            'form' => $form,
            'page_title' => 'Create component connection',
            'is_edit' => false,
        ]);
    }

    /**
     * Edits an existing component-to-model connection.
     *
     * After a successful update, the administrator is returned to the
     * component connection listing rather than the component catalog.
     */
    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $connection = $this->connectionService->findById($id);

        if (!$connection instanceof HardwareComponentConnection) {
            throw $this->createNotFoundException('Hardware component connection not found.');
        }

        $data = HardwareComponentConnectionAdminData::fromEntity($connection);

        $form = $this->createForm(HardwareComponentConnectionAdminType::class, $data);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->connectionService->update($connection, $data);

                $this->addFlash('success', 'Hardware component connection updated successfully.');

                return $this->redirectToRoute('admin_hardware_component_connection_index');
            }
            catch (DomainException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/component_connection/form.html.twig', [
            'form' => $form,
            'page_title' => 'Edit component connection',
            'is_edit' => true,
            'connection' => $connection,
        ]);
    }
}
