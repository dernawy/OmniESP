<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Sends password-reset notifications.
 *
 * This service generates an absolute password-reset URL, renders the
 * corresponding email templates and sends the email to the user.
 *
 * Plaintext reset tokens are used only to construct the URL and are
 * never stored by this service.
 */
final readonly class PasswordResetMailer
{
    public function __construct(private MailerInterface $mailer, private Environment $twig, private UrlGeneratorInterface $urlGenerator, #[Autowire('%env(MAILER_FROM)%')] private string $senderAddress,) {
    }

    /**
     * Sends a password-reset email.
     *
     * @param string $recipientEmail Recipient's email address.
     * @param string $recipientName Recipient's display name.
     * @param string $resetToken Plaintext password-reset token.
     * @param string $locale Locale used to generate the reset URL.
     * @throws TransportExceptionInterface
     */
    public function sendPasswordResetEmail(string $recipientEmail, string $recipientName, string $resetToken, string $locale): void {
        // Generate an absolute URL so the user can open it from any device.
        $resetUrl = $this->urlGenerator->generate('app_reset_password', ['_locale' => $locale, 'token' => $resetToken,], UrlGeneratorInterface::ABSOLUTE_URL);

        // Render the HTML version of the email.
        $htmlContent = $this->twig->render(
            'email/password_reset.html.twig',
            [
                'recipientName' => $recipientName,
                'resetUrl' => $resetUrl,
            ]
        );

        // Render the plain-text version for email clients without HTML support.
        $textContent = $this->twig->render(
            'email/password_reset.txt.twig',
            [
                'recipientName' => $recipientName,
                'resetUrl' => $resetUrl,
            ]
        );

        // Construct the email message.
        $email = (new Email())->from($this->senderAddress)->to($recipientEmail)->subject('Reset your OmniESP password')->html($htmlContent)->text($textContent);

        // Send the message using Symfony Mailer.
        $this->mailer->send($email);
    }
}
