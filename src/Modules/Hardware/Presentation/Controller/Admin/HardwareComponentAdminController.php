<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use App\Modules\Hardware\Application\DTO\HardwareComponentAdminData;
use App\Modules\Hardware\Application\Service\Admin\HardwareComponentAdminService;
use App\Modules\Hardware\Domain\Entity\HardwareComponent;
use App\Modules\Hardware\Presentation\Form\Admin\HardwareComponentAdminType;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Handles administrator operations for hardware components.
 *
 * All actions require the platform administrator role. Business rules and
 * persistence are delegated to the application service.
 */
#[Route(
    '/admin/hardware/components',
    name: 'admin_hardware_component_'
)]
#[IsGranted('ROLE_ADMIN')]
final class HardwareComponentAdminController extends AbstractController
{
    public function __construct(
        private readonly HardwareComponentAdminService $componentService,
    ) {
    }

    /**
     * Displays the active hardware components.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render(
            'modules/admin/hardware/component/index.html.twig',
            [
                'components' => $this->componentService->findAllActive(),
            ]
        );
    }

    /**
     * Creates a hardware component.
     *
     * The form is protected by Symfony CSRF validation. Persistence is
     * performed only after successful form submission and validation.
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = new HardwareComponentAdminData();

        $form = $this->createForm(
            HardwareComponentAdminType::class,
            $data,
            ['is_edit' => false]
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->componentService->create($data);

                $this->addFlash(
                    'success',
                    'Hardware component created successfully.'
                );

                return $this->redirectToRoute(
                    'admin_hardware_component_index'
                );
            } catch (DomainException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render(
            'modules/admin/hardware/component/form.html.twig',
            [
                'form' => $form,
                'page_title' => 'Create hardware component',
                'is_edit' => false,
            ]
        );
    }

    /**
     * Edits an existing hardware component.
     *
     * The component code is immutable after creation. The form receives
     * its existing value through the DTO and disables that field in edit
     * mode.
     */
    #[Route(
        '/{id}/edit',
        name: 'edit',
        requirements: ['id' => '[0-9a-fA-F-]{36}'],
        methods: ['GET', 'POST']
    )]
    public function edit(string $id, Request $request): Response
    {
        $component = $this->componentService->findById($id);

        if (!$component instanceof HardwareComponent) {
            throw $this->createNotFoundException(
                'Hardware component not found.'
            );
        }

        $data = HardwareComponentAdminData::fromEntity($component);

        $form = $this->createForm(
            HardwareComponentAdminType::class,
            $data,
            ['is_edit' => true]
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->componentService->update($component, $data);

                $this->addFlash(
                    'success',
                    'Hardware component updated successfully.'
                );

                return $this->redirectToRoute(
                    'admin_hardware_component_index'
                );
            } catch (DomainException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render(
            'modules/admin/hardware/component/form.html.twig',
            [
                'form' => $form,
                'page_title' => 'Edit hardware component',
                'is_edit' => true,
                'component' => $component,
            ]
        );
    }
}
