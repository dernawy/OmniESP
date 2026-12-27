<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use App\Modules\Hardware\Application\DTO\HardwareManufacturerAdminData;
use App\Modules\Hardware\Application\Service\HardwareManufacturerAdministrationService;
use App\Modules\Hardware\Domain\Repository\HardwareManufacturerRepositoryInterface;
use App\Modules\Hardware\Presentation\Form\Admin\HardwareManufacturerAdminType;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Provides manufacturer administration pages.
 */
#[Route('/admin/hardware/manufacturers', name: 'admin_hardware_manufacturer_')]
#[IsGranted('ROLE_ADMIN')]
final class HardwareManufacturerAdminController extends AbstractController
{
    public function __construct(private readonly HardwareManufacturerRepositoryInterface $manufacturerRepository, private readonly HardwareManufacturerAdministrationService $administrationService,) {
    }

    /**
     * Lists all manufacturers, including inactive ones.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('modules/admin/hardware/manufacturer/index.html.twig',
            ['manufacturers' => $this->manufacturerRepository->findAll()]
        );
    }

    /**
     * Creates a manufacturer.
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = new HardwareManufacturerAdminData();

        $form = $this->createForm(HardwareManufacturerAdminType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                /** @var HardwareManufacturerAdminData $submittedData */
                $submittedData = $form->getData();

                $this->administrationService->create($submittedData);

                $this->addFlash('success', 'Manufacturer created successfully.');

                return $this->redirectToRoute('admin_hardware_manufacturer_index');
            }
            catch (DomainException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render(
            'modules/admin/hardware/manufacturer/form.html.twig',
            [
                'form' => $form,
                'page_title' => 'Create manufacturer',
                'is_edit' => false,
            ]
        );
    }

    /**
     * Edits a manufacturer's mutable properties.
     */
    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $manufacturer = $this->manufacturerRepository->findById($id);

        if ($manufacturer === null) {
            throw $this->createNotFoundException('Manufacturer not found.');
        }

        $data = HardwareManufacturerAdminData::fromEntity($manufacturer);

        $form = $this->createForm(HardwareManufacturerAdminType::class, $data, ['is_edit' => true]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                /** @var HardwareManufacturerAdminData $submittedData */
                $submittedData = $form->getData();

                $this->administrationService->update($id, $submittedData);

                $this->addFlash('success', 'Manufacturer updated successfully.');

                return $this->redirectToRoute('admin_hardware_manufacturer_index');
            }
            catch (DomainException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render(
            'modules/admin/hardware/manufacturer/form.html.twig',
            [
                'form' => $form,
                'page_title' => 'Edit manufacturer',
                'is_edit' => true,
            ]
        );
    }
}
