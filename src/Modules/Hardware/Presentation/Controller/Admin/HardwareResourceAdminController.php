<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use App\Modules\Hardware\Application\DTO\HardwareResourceAdminData;
use App\Modules\Hardware\Application\Service\Admin\HardwareResourceAdminService;
use App\Modules\Hardware\Domain\Entity\HardwareResource;
use App\Modules\Hardware\Presentation\Form\Admin\HardwareResourceAdminType;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Handles administrator operations for hardware resources.
 *
 * Resources describe model-specific capabilities such as GPIO pins,
 * interfaces, timers, memory, or other allocatable hardware resources.
 *
 * All resource operations are restricted to platform administrators.
 */
#[Route('/admin/hardware/resources', name: 'admin_hardware_resource_')]
#[IsGranted('ROLE_ADMIN')]
final class HardwareResourceAdminController extends AbstractController
{
    public function __construct(private readonly HardwareResourceAdminService $resourceService,) {
    }

    /**
     * Displays all registered hardware resources.
     *
     * Includes inactive resources so administrators can inspect
     * and manage the complete resource catalog.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('modules/admin/hardware/resource/index.html.twig', [
            'resources' => $this->resourceService->findAll(),
        ]);
    }

    /**
     * Creates a resource for a hardware model.
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = new HardwareResourceAdminData();

        $form = $this->createForm(HardwareResourceAdminType::class, $data, ['is_edit' => false]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $created = $this->resourceService->create($data);

                $this->addFlash('success', 'Hardware resource created successfully.');

                return $this->redirectToRoute('admin_hardware_resource_edit', ['id' => $created->getId()]);
            }
            catch (DomainException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/resource/form.html.twig', [
            'form' => $form,
            'page_title' => 'Create hardware resource',
            'is_edit' => false,
        ]);
    }

    /**
     * Edits the mutable details of an existing hardware resource.
     *
     * The model, resource code, resource type, and physical associations
     * are immutable in the domain entity and are disabled by the form
     * when editing.
     */
    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $resource = $this->resourceService->findById($id);

        if (!$resource instanceof HardwareResource) {
            throw $this->createNotFoundException('Hardware resource not found.');
        }

        $data = HardwareResourceAdminData::fromEntity($resource);

        $form = $this->createForm(HardwareResourceAdminType::class, $data, ['is_edit' => true]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                $this->resourceService->update($resource, $data);

                $this->addFlash('success', 'Hardware resource updated successfully.');

                return $this->redirectToRoute('admin_hardware_resource_index');
            }
            catch (DomainException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/resource/form.html.twig', [
            'form' => $form,
            'page_title' => 'Edit hardware resource',
            'is_edit' => true,
            'resource' => $resource,
        ]);
    }
}
