<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller;

use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Presentation\Form\ChangePasswordFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ChangePasswordController extends AbstractController
{
    /**
     * Displays and processes the authenticated user's password-change form.
     *
     * The current password must be verified before a new password is saved.
     * The new password is hashed using Symfony's configured password hasher.
     *
     * After a successful change, the current session is invalidated so the
     * user must authenticate again using the new password.
     */
    #[Route('/{_locale<%app.supported_locales%>}/account/change-password', name: 'app_user_change_password', methods: ['GET', 'POST'])]
    public function change(Request $request, UserPasswordHasherInterface $passwordHasher, EntityManagerInterface $entityManager, #[Autowire(service: 'limiter.change_password')] RateLimiterFactory $changePasswordLimiter,): Response {

        // Retrieve the authenticated account.
        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException('An authenticated user account is required.');
        }

        // Create and handle the password-change form.
        $form = $this->createForm(ChangePasswordFormType::class);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

            // Build a limiter key specific to this account and IP address.
            $limiterKey = sprintf('user_%s_ip_%s', $user->getId(), $request->getClientIp() ?? 'unknown');

            // Consume one password-change attempt.
            $limit = $changePasswordLimiter->create($limiterKey)->consume();

            if (!$limit->isAccepted()) {

                $this->addFlash('error', 'Too many password change attempts. Please try again later.');

                return $this->redirectToRoute('app_user_change_password', ['_locale' => $request->getLocale()]);
            }

            $currentPassword = (string) $form->get('currentPassword')->getData();

            $newPassword = (string) $form->get('newPassword')->getData();

            // Verify the existing password before allowing the change.
            if (!$passwordHasher->isPasswordValid($user, $currentPassword)) {
                $form->get('currentPassword')->addError(new \Symfony\Component\Form\FormError('Your current password is incorrect.'));
            }
            else
            {
                // Hash the new password using the configured password hasher.
                $hashedPassword = $passwordHasher->hashPassword($user, $newPassword);

                // Update the account's password.
                $user->setPassword($hashedPassword);

                // Persist the password change.
                $entityManager->flush();

                // Invalidate the current session to require fresh authentication.
                if ($request->hasSession()) {
                    $request->getSession()->invalidate();
                }

                // Inform the user after the session has been invalidated.
                $this->addFlash('success', 'Your password has been changed. Please sign in again.');

                return $this->redirectToRoute('app_login', ['_locale' => $request->getLocale(),]);
            }
        }

        return $this->render('profile/change_password.html.twig', [
                'passwordForm' => $form->createView(),
            ]
        );
    }
}

