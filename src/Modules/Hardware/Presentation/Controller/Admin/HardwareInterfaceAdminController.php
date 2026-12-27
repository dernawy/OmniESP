<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use App\Modules\Hardware\Application\DTO\HardwareInterfaceAdminData;
use App\Modules\Hardware\Application\Service\Admin\HardwareInterfaceAdminService;
use App\Modules\Hardware\Domain\Entity\HardwareInterface;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use App\Modules\Hardware\Presentation\Form\Admin\HardwareInterfaceAdminType;
use DomainException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Handles administrator operations for hardware interfaces.
 *
 * Provides global and model-specific listings, creation and editing.
 * Pin assignments remain managed by the dedicated
 * HardwareInterfacePinAssignmentAdminController.
 *
 * All operations require ROLE_ADMIN.
 */
#[Route(
    '/admin/hardware/interfaces',
    name: 'admin_hardware_interface_'
)]
#[IsGranted('ROLE_ADMIN')]
final class HardwareInterfaceAdminController extends AbstractController
{
    public function __construct(private readonly HardwareInterfaceAdminService $interfaceService, private readonly HardwareModelRepositoryInterface $modelRepository,) {
    }

    /**
     * Displays all interfaces or filters them by hardware model.
     *
     * When modelId is supplied, the model is resolved before retrieving
     * its interfaces. Invalid model identifiers produce a 404 response.
     *
     * @return Response Rendered interface listing.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $modelId = $request->query->get('modelId');
        $selectedModel = null;

        if ($modelId !== null) {

            if (!is_string($modelId) || trim($modelId) === '') {
                throw $this->createNotFoundException('The requested hardware model was not found.');
            }

            $selectedModel = $this->modelRepository->findById(trim($modelId));

            if (!$selectedModel instanceof HardwareModel) {
                throw $this->createNotFoundException('The requested hardware model was not found.');
            }

            $interfaces = $this->interfaceService->findByModel($selectedModel);
        }
        else
        {
            $interfaces = $this->interfaceService->findAll();
        }

        return $this->render('modules/admin/hardware/interface/index.html.twig', [
            'interfaces' => $interfaces,
            'selectedModel' => $selectedModel,
        ]);
    }

    /**
     * Creates an interface for a hardware model.
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = new HardwareInterfaceAdminData();

        $form = $this->createForm(HardwareInterfaceAdminType::class, $data, ['edit_mode' => false]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $created = $this->interfaceService->create($data);

                $this->addFlash('success', 'Hardware interface created successfully.');

                return $this->redirectToRoute('admin_hardware_interface_edit', ['id' => $created->getId()]);
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/interface/form.html.twig', [
            'form' => $form,
            'page_title' => 'Create hardware interface',
            'is_edit' => false,
        ]);
    }

    /**
     * Edits the mutable details of an existing hardware interface.
     */
    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request,): Response {

        $interface = $this->interfaceService->findById($id);

        if (!$interface instanceof HardwareInterface) {
            throw $this->createNotFoundException('Hardware interface not found.');
        }

        $data = HardwareInterfaceAdminData::fromEntity($interface);

        $form = $this->createForm(HardwareInterfaceAdminType::class, $data, ['edit_mode' => true]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->interfaceService->update($interface, $data);

                $this->addFlash('success', 'Hardware interface updated successfully.');

                return $this->redirectToRoute('admin_hardware_interface_index');
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/interface/form.html.twig', [
            'form' => $form,
            'page_title' => 'Edit hardware interface',
            'is_edit' => true,
            'hardwareInterface' => $interface,
        ]);
    }
}
