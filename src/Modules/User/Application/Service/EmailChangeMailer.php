<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Service;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Sends email-change verification messages.
 *
 * The verification message is sent to the proposed new email address.
 * The current account email is not changed by this mailer.
 */
final readonly class EmailChangeMailer
{
    public function __construct(private MailerInterface $mailer, private Environment $twig, private UrlGeneratorInterface $urlGenerator, #[Autowire('%env(MAILER_FROM)%')] private string $senderAddress,) {
    }

    /**
     * Sends a verification link to the proposed email address.
     *
     * @param string $recipientEmail The proposed new email address.
     * @param string $recipientName The account holder's display name.
     * @param string $verificationToken The plaintext verification token.
     * @param string $locale The locale used to generate the verification URL.
     * @throws TransportExceptionInterface
     */
    public function sendVerificationEmail(string $recipientEmail, string $recipientName, string $verificationToken, string $locale,): void {
        $verificationUrl = $this->urlGenerator->generate('app_verify_email_change', [
                '_locale' => $locale,
                'token' => $verificationToken,
            ],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        $email = (new TemplatedEmail())->from(new Address($this->senderAddress, 'OmniESP'))->to($recipientEmail)->subject('Verify your new OmniESP email address')
            ->htmlTemplate('email/email_change_verification.html.twig')
            ->textTemplate('email/email_change_verification.txt.twig')
            ->context(['recipientName' => $recipientName, 'verificationUrl' => $verificationUrl, 'recipientEmail' => $recipientEmail,]);

        $this->mailer->send($email);
    }
}
