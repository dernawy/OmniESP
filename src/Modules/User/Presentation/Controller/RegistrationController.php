<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller;

use App\Modules\User\Application\Exception\UserRegistrationException;
use App\Modules\User\Application\Service\EmailVerificationMailer;
use App\Modules\User\Application\Service\UserRegistrationService;
use App\Modules\User\Presentation\Form\RegistrationFormType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Handles the public user registration interface.
 *
 * Responsibilities:
 * - Display the registration form.
 * - Process and validate submitted registration data.
 * - Delegate account creation to UserRegistrationService.
 * - Display registration errors without exposing internal details.
 * - Redirect successfully registered users to the confirmation page.
 *
 * Password hashing, account persistence and verification-token issuance
 * are deliberately delegated to the application service.
 */
final class RegistrationController extends AbstractController
{
    /**
     * Displays and processes the public registration form.
     *
     * The form performs its own input validation, including password
     * confirmation and CSRF protection.
     *
     * If registration succeeds, the user is redirected to a confirmation
     * page. The verification token is deliberately not exposed in the
     * HTTP response.
     *
     * @param Request $request Current HTTP request.
     * @param UserRegistrationService $registrationService
     *        Application service responsible for creating user accounts.
     *
     * @return Response Rendered form or redirect response.
     */
    #[Route('/{_locale<%app.supported_locales%>}/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(Request $request, UserRegistrationService $registrationService, EmailVerificationMailer $emailVerificationMailer): Response {
        /*
         * Create the registration form.
         *
         * Registration uses array data rather than binding directly
         * to the Doctrine User entity.
         */
        $form = $this->createForm(RegistrationFormType::class);

        /*
         * Bind submitted request data and execute form validation.
         */
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array<string, mixed> $data */
            $data = $form->getData();

            /*
             * The password field is deliberately unmapped.
             * Retrieve it directly from the form and never add it
             * to the User entity as plain text.
             */
            $plainPassword = (string) $form->get('plainPassword')->getData();

            try {
                /*
                 * Create the pending account and issue its verification
                 * token through the application service.
                 *
                 * The token is intentionally not stored in the session,
                 * displayed, logged or passed to the success template.
                 */
                // Register the user and retrieve the plaintext email verification token.
                $verificationToken = $registrationService->register((string) $data['firstName'], (string) $data['lastName'], (string) $data['username'], (string) $data['email'], $plainPassword);

                // Send the account verification email.
                $emailVerificationMailer->sendVerificationEmail((string) $data['email'], (string) $data['firstName'], $verificationToken, $request->getLocale());

                /*
                 * Redirect after successful POST to prevent accidental
                 * duplicate submissions when the page is refreshed.
                 */
                return $this->redirectToRoute('app_register_success', ['_locale' => $request->getLocale()]);
            }
            catch (UserRegistrationException $exception) {
                /*
                 * Attach business validation errors to their associated
                 * form fields when possible.
                 */
                $field = $exception->getField();

                if ($field !== null && $form->has($field)) {
                    $form->get($field)->addError(new FormError($exception->getMessage()));
                }
                else
                {
                    $form->addError(new FormError($exception->getMessage()));
                }
            }
        }

        return $this->render(
            'registration/register.html.twig',
            [
                'registrationForm' => $form->createView(),
            ]
        );
    }

    /**
     * Displays the registration confirmation page.
     *
     * This page confirms that the account was created, but does not
     * claim that an email was sent. Email delivery is a separate
     * integration that has not yet been configured.
     *
     * @return Response Rendered registration confirmation page.
     */
    #[Route('/{_locale<%app.supported_locales%>}/register/success', name: 'app_register_success', methods: ['GET'])]
    public function success(): Response
    {
        return $this->render('registration/registration_success.html.twig');
    }
}
