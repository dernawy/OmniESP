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
 * Sends email verification notifications to newly registered users.
 *
 * This service is responsible for constructing the verification URL,
 * rendering the email templates and sending the resulting message.
 */
final readonly class EmailVerificationMailer
{
    public function __construct(private MailerInterface $mailer, private Environment $twig, private UrlGeneratorInterface $urlGenerator, #[Autowire('%env(MAILER_FROM)%')] private string $senderAddress,) {
    }

    /**
     * Sends an account verification email.
     *
     * @param string $recipientEmail Recipient's email address.
     * @param string $recipientName Recipient's display name.
     * @param string $verificationToken Plaintext verification token.
     * @param string $locale Locale used to generate the verification URL.
     * @throws TransportExceptionInterface
     */
    public function sendVerificationEmail(string $recipientEmail, string $recipientName, string $verificationToken, string $locale): void {

        // Generate an absolute URL so the recipient can open it from anywhere.
        $verificationUrl = $this->urlGenerator->generate(
            'app_verify_email',
            [
                '_locale' => $locale,
                'token' => $verificationToken,
            ],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        // Render the HTML and plain-text versions of the email.
        $htmlContent = $this->twig->render(
            'email/verification.html.twig',
            [
                'recipientName' => $recipientName,
                'verificationUrl' => $verificationUrl,
            ]
        );

        $textContent = $this->twig->render(
            'email/verification.txt.twig',
            [
                'recipientName' => $recipientName,
                'verificationUrl' => $verificationUrl,
            ]
        );

        // Construct and send the email.
        $email = (new Email())
            ->from($this->senderAddress)
            ->to($recipientEmail)
            ->subject('Verify your OmniESP account')
            ->html($htmlContent)
            ->text($textContent);

        $this->mailer->send($email);
    }
}
