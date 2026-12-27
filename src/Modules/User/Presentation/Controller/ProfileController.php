<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller;

use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Domain\Repository\UserRepositoryInterface;
use App\Modules\User\Presentation\Form\ProfileFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ProfileController extends AbstractController
{
    /**
     * Displays and processes the authenticated user's profile.
     *
     * Users can update their first name, last name and username.
     * Email changes are intentionally excluded from this operation.
     *
     * Username uniqueness is checked before persisting the changes.
     * The database's unique constraint remains the final protection
     * against concurrent duplicate username submissions.
     */
    #[Route('/{_locale<%app.supported_locales%>}/account/profile', name: 'app_user_profile', methods: ['GET', 'POST'])]
    public function edit(Request $request, UserRepositoryInterface $userRepository, EntityManagerInterface $entityManager): Response {

        // Ensure that the authenticated account is a User entity.
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('An authenticated user account is required.');
        }

        // Preserve the current username for comparison and normalization.
        $originalUsername = $user->getUsername();

        // Build the profile form using the authenticated user's data.
        $form = $this->createForm(ProfileFormType::class, $user);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Normalize the submitted username consistently.
            $newUsername = mb_strtolower(trim($user->getUsername()));

            // Check whether another account already uses this username.
            $existingUser = $userRepository->findByUsername($newUsername);

            if ($existingUser !== null && $existingUser !== $user) {$form->get('username')->addError(new \Symfony\Component\Form\FormError('This username is already in use.'));
            }
            else
            {
                // Persist the normalized username.
                $user->setUsername($newUsername);

                try {
                    // Save all profile changes.
                    $entityManager->flush();

                    $this->addFlash('success', 'Your profile has been updated successfully.');

                    return $this->redirectToRoute('app_user_profile', ['_locale' => $request->getLocale()]);
                }
                catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
                    // Handle a possible concurrent username registration.
                    $user->setUsername($originalUsername);

                    $form->get('username')->addError(new \Symfony\Component\Form\FormError('This username is already in use.'));
                }
            }
        }

        return $this->render('profile/profile.html.twig',
            [
                'profileForm' => $form->createView(),
                'user' => $user,
            ]
        );
    }
}
