<?php

declare(strict_types=1);

namespace App\Modules\User\Presentation\Controller;

use App\Modules\User\Application\Exception\EmailChangeException;
use App\Modules\User\Application\Service\EmailChangeMailer;
use App\Modules\User\Application\Service\EmailChangeService;
use App\Modules\User\Domain\Entity\User;
use App\Modules\User\Presentation\Form\ChangeEmailFormType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Handles authenticated requests to change an account email address.
 *
 * The controller never changes the official email address directly.
 * It asks the application service to create a pending change and sends
 * a verification message to the proposed address.
 */
final class ChangeEmailController extends AbstractController
{
    /**
     * Displays and processes the email-change form.
     *
     * @param Request $request The current HTTP request.
     * @param EmailChangeService $emailChangeService Handles the domain operation.
     * @param EmailChangeMailer $emailChangeMailer Sends the verification message.
     */
    #[Route('/{_locale<%app.supported_locales%>}/account/change-email', name: 'app_user_change_email', methods: ['GET', 'POST'],)]
    public function changeEmail(Request $request, EmailChangeService $emailChangeService, EmailChangeMailer $emailChangeMailer, #[Autowire(service: 'limiter.change_email')] RateLimiterFactory $changeEmailLimiter,): Response {

        $this->denyAccessUnlessGranted('ROLE_USER');

        $user = $this->getUser();

        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(ChangeEmailFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{email: string} $data */
            $data = $form->getData();

            // Build a limiter key specific to this account and IP address.
            $limiterKey = sprintf('user_%s_ip_%s', $user->getId(), $request->getClientIp() ?? 'unknown');

            // Consume one email-change request attempt.
            $limit = $changeEmailLimiter->create($limiterKey)->consume();

            if (!$limit->isAccepted()) {
                $this->addFlash('error', 'Too many email-change requests. Please try again later.');

                return $this->redirectToRoute('app_user_change_email', ['_locale' => $request->getLocale()]);
            }

            try {
                $verificationToken = $emailChangeService->requestEmailChange($user, (string) $data['email'],);

                $emailChangeMailer->sendVerificationEmail((string) $data['email'], $user->getFirstName(), $verificationToken, $request->getLocale(),);

                $this->addFlash('success', 'A verification link has been sent to your new email address. Your current email address remains active until verification is completed.',);

                return $this->redirectToRoute('app_user_profile', ['_locale' => $request->getLocale(),]);
            }
            catch (EmailChangeException $exception) {
                $form->get('email')->addError(new \Symfony\Component\Form\FormError($exception->getMessage(),),);
            }
            catch (\DateMalformedStringException|TransportExceptionInterface $e) {
            }
        }

        return $this->render('profile/change_email.html.twig', [
            'form' => $form,
            'user' => $user,
        ]);
    }
}
