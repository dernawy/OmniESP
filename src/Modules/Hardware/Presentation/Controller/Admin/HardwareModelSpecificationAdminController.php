<?php

declare(strict_types=1);

namespace App\Modules\Hardware\Presentation\Controller\Admin;

use App\Modules\Hardware\Application\DTO\HardwareModelSpecificationAdminData;
use App\Modules\Hardware\Application\Service\Admin\HardwareModelSpecificationAdminService;
use App\Modules\Hardware\Domain\Entity\HardwareModel;
use App\Modules\Hardware\Domain\Entity\HardwareModelSpecification;
use App\Modules\Hardware\Domain\Repository\HardwareModelRepositoryInterface;
use App\Modules\Hardware\Presentation\Form\Admin\HardwareModelSpecificationAdminType;
use DomainException;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Handles technical specification administration for hardware models.
 *
 * Provides global and model-specific listings, creation and editing.
 *
 * Each hardware model can have only one technical specification.
 * All operations require ROLE_ADMIN.
 */
#[Route(
    '/admin/hardware/specifications',
    name: 'admin_hardware_specification_'
)]
#[IsGranted('ROLE_ADMIN')]
final class HardwareModelSpecificationAdminController extends AbstractController
{
    public function __construct(
        private readonly HardwareModelSpecificationAdminService $specificationService,
        private readonly HardwareModelRepositoryInterface $modelRepository,
    ) {
    }

    /**
     * Displays all specifications or filters them by hardware model.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $modelId = $request->query->get('modelId');
        $selectedModel = null;

        if ($modelId !== null) {
            if (!is_string($modelId) || trim($modelId) === '') {
                throw $this->createNotFoundException(
                    'The requested hardware model was not found.'
                );
            }

            $selectedModel = $this->modelRepository->findById(trim($modelId));

            if (!$selectedModel instanceof HardwareModel) {
                throw $this->createNotFoundException(
                    'The requested hardware model was not found.'
                );
            }

            $specification = $this->specificationService->findByHardwareModel(
                $selectedModel
            );

            $specifications = $specification !== null
                ? [$specification]
                : [];
        } else {
            $specifications = $this->specificationService->findAll();
        }

        return $this->render(
            'modules/admin/hardware/specification/index.html.twig',
            [
                'specifications' => $specifications,
                'selectedModel' => $selectedModel,
            ]
        );
    }

    /**
     * Creates a technical specification for a hardware model.
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $data = new HardwareModelSpecificationAdminData();

        $form = $this->createForm(
            HardwareModelSpecificationAdminType::class,
            $data,
            ['edit_mode' => false]
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $created = $this->specificationService->create($data);

                $this->addFlash(
                    'success',
                    'Hardware model specification created successfully.'
                );

                return $this->redirectToRoute(
                    'admin_hardware_specification_edit',
                    ['id' => $created->getId()]
                );
            } catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash(
                    'danger',
                    $exception->getMessage()
                );
            }
        }

        return $this->render(
            'modules/admin/hardware/specification/form.html.twig',
            [
                'form' => $form,
                'page_title' => 'Create hardware model specification',
                'is_edit' => false,
            ]
        );
    }

    /**
     * Edits an existing hardware model specification.
     *
     * The owning hardware model is immutable after specification creation.
     */
    #[Route(
        '/{id}/edit',
        name: 'edit',
        requirements: ['id' => '[0-9a-fA-F-]{36}'],
        methods: ['GET', 'POST']
    )]
    public function edit(
        string $id,
        Request $request,
    ): Response {
        $specification = $this->specificationService->findById($id);

        if (!$specification instanceof HardwareModelSpecification) {
            throw $this->createNotFoundException(
                'Hardware model specification not found.'
            );
        }

        $data = HardwareModelSpecificationAdminData::fromEntity(
            $specification
        );

        $form = $this->createForm(
            HardwareModelSpecificationAdminType::class,
            $data,
            ['edit_mode' => true]
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->specificationService->update(
                    $specification,
                    $data
                );

                $this->addFlash(
                    'success',
                    'Hardware model specification updated successfully.'
                );

                return $this->redirectToRoute(
                    'admin_hardware_specification_index'
                );
            } catch (DomainException | InvalidArgumentException $exception) {
                $this->addFlash(
                    'danger',
                    $exception->getMessage()
                );
            }
        }

        return $this->render(
            'modules/admin/hardware/specification/form.html.twig',
            [
                'form' => $form,
                'page_title' => 'Edit hardware model specification',
                'is_edit' => true,
                'specification' => $specification,
            ]
        );
    }
}
