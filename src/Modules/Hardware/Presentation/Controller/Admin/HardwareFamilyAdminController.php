<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use App\Modules\Hardware\Application\DTO\HardwareFamilyAdminData;
use App\Modules\Hardware\Application\Service\HardwareFamilyAdministrationService;
use App\Modules\Hardware\Domain\Repository\HardwareFamilyRepositoryInterface;
use App\Modules\Hardware\Presentation\Form\Admin\HardwareFamilyAdminType;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Provides administration pages for hardware families.
 *
 * All operations are restricted to administrators. The controller
 * delegates domain changes and persistence to the application service.
 */
#[Route('/admin/hardware/families', name: 'admin_hardware_family_')]
#[IsGranted('ROLE_ADMIN')]
final class HardwareFamilyAdminController extends AbstractController
{
    public function __construct(private readonly HardwareFamilyRepositoryInterface $familyRepository, private readonly HardwareFamilyAdministrationService $administrationService,) {
    }

    /**
     * Displays all hardware families, including inactive ones.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('modules/admin/hardware/family/index.html.twig', ['families' => $this->familyRepository->findAll(),]);
    }

    /**
     * Displays and processes the form for creating a family.
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = new HardwareFamilyAdminData();

        $form = $this->createForm(HardwareFamilyAdminType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {
                /** @var HardwareFamilyAdminData $submittedData */
                $submittedData = $form->getData();

                $this->administrationService->create($submittedData);

                $this->addFlash('success', 'Hardware family created successfully.');

                return $this->redirectToRoute('admin_hardware_family_index');
            }
            catch (DomainException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/family/form.html.twig', ['form' => $form, 'page_title' => 'Create hardware family', 'is_edit' => false,]);
    }

    /**
     * Displays and processes the form for editing a family.
     *
     * Immutable properties are populated for display but disabled
     * in the form and are never passed to the domain update methods.
     */
    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $family = $this->familyRepository->findById($id);

        if ($family === null) {
            throw $this->createNotFoundException('Hardware family not found.');
        }

        $data = HardwareFamilyAdminData::fromEntity($family);

        $form = $this->createForm(HardwareFamilyAdminType::class, $data, ['is_edit' => true,]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                /** @var HardwareFamilyAdminData $submittedData */
                $submittedData = $form->getData();

                $this->administrationService->update($id, $submittedData);

                $this->addFlash('success', 'Hardware family updated successfully.');

                return $this->redirectToRoute('admin_hardware_family_index');
            }
            catch (DomainException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/family/form.html.twig', [
            'form' => $form,
            'page_title' => 'Edit hardware family',
            'is_edit' => true,
        ]);
    }
}
