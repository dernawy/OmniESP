<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use App\Modules\Hardware\Application\DTO\HardwarePinAdminData;
use App\Modules\Hardware\Application\Service\Admin\HardwarePinAdminService;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwarePin;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use App\Modules\Hardware\Presentation\Form\Admin\HardwarePinAdminType;
use DomainException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Handles administrator operations for hardware pins.
 *
 * Provides global and model-specific listings, creation and editing.
 * Pin assignment to interfaces remains managed through the
 * dedicated HardwareInterfacePinAssignmentAdminController.
 *
 * All operations require ROLE_ADMIN.
 */
#[Route('/admin/hardware/pins', name: 'admin_hardware_pin_')]
#[IsGranted('ROLE_ADMIN')]
final class HardwarePinAdminController extends AbstractController
{
    public function __construct(private readonly HardwarePinAdminService $pinService, private readonly HardwareModelRepositoryInterface $modelRepository,) {
    }

    /**
     * Displays all pins or filters them by hardware model.
     *
     * An invalid model identifier produces a 404 response.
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

            $pins = $this->pinService->findByModel($selectedModel);
        }
        else
        {
            $pins = $this->pinService->findAll();
        }

        return $this->render('modules/admin/hardware/pin/index.html.twig', [
            'pins' => $pins,
            'selectedModel' => $selectedModel,
        ]);
    }

    /**
     * Creates a pin for a hardware model.
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = new HardwarePinAdminData();

        $form = $this->createForm(HardwarePinAdminType::class, $data, ['edit_mode' => false]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $created = $this->pinService->create($data);

                $this->addFlash('success', 'Hardware pin created successfully.');

                return $this->redirectToRoute('admin_hardware_pin_edit', ['id' => $created->getId()]);
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/pin/form.html.twig', [
            'form' => $form,
            'page_title' => 'Create hardware pin',
            'is_edit' => false,
        ]);
    }

    /**
     * Edits mutable properties of an existing hardware pin.
     *
     * The owning model, identifier and pin type are immutable.
     */
    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request,): Response {

        $pin = $this->pinService->findById($id);

        if (!$pin instanceof HardwarePin) {
            throw $this->createNotFoundException('Hardware pin not found.');
        }

        $data = HardwarePinAdminData::fromEntity($pin);

        $form = $this->createForm(HardwarePinAdminType::class, $data, ['edit_mode' => true]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->pinService->update($pin, $data);

                $this->addFlash('success', 'Hardware pin updated successfully.');

                return $this->redirectToRoute('admin_hardware_pin_index');
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/pin/form.html.twig', [
            'form' => $form,
            'page_title' => 'Edit hardware pin',
            'is_edit' => true,
            'pin' => $pin,
        ]);
    }
}
