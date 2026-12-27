<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use App\Modules\Hardware\Application\DTO\HardwareInterfacePinAssignmentAdminData;
use App\Modules\Hardware\Application\Service\HardwareInterfacePinAssignmentAdministrationService;
use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Repository\HardwareInterfacePinAssignmentRepositoryInterface;
use App\Modules\Hardware\Domain\Repository\HardwareInterfaceRepositoryInterface;
use App\Modules\Hardware\Presentation\Form\Admin\HardwareInterfacePinAssignmentAdminType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/hardware/interfaces/{interfaceId}/assignments', name: 'admin_hardware_interface_assignment_')]
#[IsGranted('ROLE_ADMIN')]
final class HardwareInterfacePinAssignmentAdminController extends AbstractController
{
    public function __construct(private readonly HardwareInterfaceRepositoryInterface $interfaceRepository, private readonly HardwareInterfacePinAssignmentRepositoryInterface $assignmentRepository, private readonly HardwareInterfacePinAssignmentAdministrationService $administrationService,) {
    }

    /**
     * Displays all pin assignments for the selected interface.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(string $interfaceId): Response
    {
        $hardwareInterface = $this->getHardwareInterface($interfaceId);

        return $this->render('modules/admin/hardware/interface/assignments/index.html.twig', [
            'hardwareInterface' => $hardwareInterface,
            'assignments' => $this->assignmentRepository->findByInterfaceId($interfaceId),
        ]);
    }

    /**
     * Creates a new pin assignment for the selected interface.
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, string $interfaceId): Response
    {
        $hardwareInterface = $this->getHardwareInterface($interfaceId);

        $data = new HardwareInterfacePinAssignmentAdminData();

        $form = $this->createForm(HardwareInterfacePinAssignmentAdminType::class, $data, ['hardware_interface' => $hardwareInterface, 'edit_mode' => false,]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $this->administrationService->create($interfaceId, $data);

            $this->addFlash('success', 'Hardware pin assignment created successfully.');

            return $this->redirectToRoute('admin_hardware_interface_assignment_index', ['interfaceId' => $interfaceId]);
        }

        return $this->render('modules/admin/hardware/interface/assignments/form.html.twig', [
            'form' => $form,
            'hardwareInterface' => $hardwareInterface,
            'pageTitle' => 'Add interface pin assignment',
        ]);
    }

    /**
     * Edits the signal metadata of an existing pin assignment.
     */
    #[Route('/{assignmentId}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, string $interfaceId, string $assignmentId): Response {

        $hardwareInterface = $this->getHardwareInterface($interfaceId);

        $assignment = $this->assignmentRepository->findById($assignmentId);

        if ($assignment === null || $assignment->getHardwareInterface()->getId() !== $hardwareInterface->getId()) {
            throw $this->createNotFoundException('The interface pin assignment was not found.');
        }

        $data = HardwareInterfacePinAssignmentAdminData::fromEntity($assignment);

        $form = $this->createForm(HardwareInterfacePinAssignmentAdminType::class, $data, ['hardware_interface' => $hardwareInterface, 'edit_mode' => true,]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            $this->administrationService->update($interfaceId, $assignmentId, $data);

            $this->addFlash('success', 'Hardware pin assignment updated successfully.');

            return $this->redirectToRoute('admin_hardware_interface_assignment_index', ['interfaceId' => $interfaceId]);
        }

        return $this->render('modules/admin/hardware/interface/assignments/form.html.twig', [
            'form' => $form,
            'hardwareInterface' => $hardwareInterface,
            'pageTitle' => 'Edit interface pin assignment',
        ]);
    }

    /**
     * Deletes an assignment after validating its CSRF token.
     */
    #[Route('/{assignmentId}/delete', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, string $interfaceId, string $assignmentId): Response {

        if (!$this->isCsrfTokenValid('delete_interface_pin_assignment_'.$assignmentId, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->administrationService->delete($interfaceId, $assignmentId);

        $this->addFlash('success', 'Hardware pin assignment deleted successfully.');

        return $this->redirectToRoute('admin_hardware_interface_assignment_index', ['interfaceId' => $interfaceId]);
    }

    /**
     * Retrieves the interface or returns a 404 response.
     */
    private function getHardwareInterface(string $interfaceId): HardwareInterface
    {
        $hardwareInterface = $this->interfaceRepository->findById($interfaceId);

        if ($hardwareInterface === null) {
            throw $this->createNotFoundException('Hardware interface not found.');
        }

        return $hardwareInterface;
    }
}
