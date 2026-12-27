<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use App\Modules\Hardware\Application\DTO\HardwareModelAdminData;
use App\Modules\Hardware\Application\Service\HardwareModelAdministrationService;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use App\Modules\Hardware\Presentation\Form\Admin\HardwareModelAdminType;
use DomainException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Provides hardware model administration pages.
 *
 * All actions require administrator privileges.
 */
#[Route('/admin/hardware/models', name: 'admin_hardware_model_')]
#[IsGranted('ROLE_ADMIN')]
final class HardwareModelAdminController extends AbstractController
{
    public function __construct(private readonly HardwareModelRepositoryInterface $modelRepository, private readonly HardwareModelAdministrationService $administrationService,) {
    }

    /**
     * Displays all hardware models, including inactive entries.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('modules/admin/hardware/model/index.html.twig', [
            'models' => $this->modelRepository->findAll(),
        ]);
    }

    /**
     * Displays and processes the hardware model creation form.
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = new HardwareModelAdminData();

        $form = $this->createForm(HardwareModelAdminType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                /** @var HardwareModelAdminData $submittedData */
                $submittedData = $form->getData();

                $this->administrationService->create($submittedData);

                $this->addFlash('success', 'Hardware model created successfully.');

                return $this->redirectToRoute('admin_hardware_model_index');
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/model/form.html.twig', [
            'form' => $form,
            'page_title' => 'Create hardware model',
            'is_edit' => false,
        ]);
    }

    /**
     * Displays and processes the hardware model editing form.
     */
    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $model = $this->modelRepository->findById($id);

        if ($model === null) {
            throw $this->createNotFoundException('Hardware model not found.');
        }

        $data = HardwareModelAdminData::fromEntity($model);

        $form = $this->createForm(HardwareModelAdminType::class, $data, ['is_edit' => true]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            try {

                /** @var HardwareModelAdminData $submittedData */
                $submittedData = $form->getData();

                $this->administrationService->update($id, $submittedData);

                $this->addFlash('success', 'Hardware model updated successfully.');

                return $this->redirectToRoute('admin_hardware_model_index');
            }
            catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash('danger', $exception->getMessage());
            }
        }

        return $this->render('modules/admin/hardware/model/form.html.twig', [
            'form' => $form,
            'page_title' => 'Edit hardware model',
            'is_edit' => true,
        ]);
    }
}
