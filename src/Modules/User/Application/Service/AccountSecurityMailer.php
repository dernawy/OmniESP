<?php

declare(strict_types=1);

namespace App\Modules\User\Application\Service;

use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;

/**
 * Sends security notifications for important account changes.
 *
 * Notifications are sent after the corresponding operation succeeds.
 * This service never includes passwords or authentication tokens
 * in notification messages.
 */
final readonly class AccountSecurityMailer
{
    public function __construct(private MailerInterface $mailer, #[Autowire('%env(MAILER_FROM)%')] private string $senderAddress,) {
    }

    /**
     * Notifies the previous email address that the account email changed.
     *
     * @param string $previousEmail The email address that was replaced.
     * @param string $newEmail The newly verified email address.
     * @param string $recipientName The account holder's first name.
     * @throws TransportExceptionInterface
     */
    public function sendEmailChangedNotification(string $previousEmail, string $newEmail, string $recipientName,): void {

        $email = (new TemplatedEmail())
            ->from(new Address($this->senderAddress, 'OmniESP'))
            ->to($previousEmail)
            ->subject('Your OmniESP account email was changed')
            ->htmlTemplate('modules/user/email/security_email_changed.html.twig')
            ->textTemplate('modules/user/email/security_email_changed.txt.twig')
            ->context(['recipientName' => $recipientName, 'previousEmail' => $previousEmail, 'newEmail' => $newEmail,]);

        $this->mailer->send($email);
    }

    /**
     * Notifies the account email address that its password was changed.
     *
     * @param string $recipientEmail The account's verified email address.
     * @param string $recipientName The account holder's first name.
     * @throws TransportExceptionInterface
     */
    public function sendPasswordChangedNotification(string $recipientEmail, string $recipientName,): void {

        $email = (new TemplatedEmail())
            ->from(new Address($this->senderAddress, 'OmniESP'))
            ->to($recipientEmail)
            ->subject('Your OmniESP account password was changed')
            ->htmlTemplate('modules/user/email/security_password_changed.html.twig')
            ->textTemplate('modules/user/email/security_password_changed.txt.twig')
            ->context(['recipientName' => $recipientName,]);

        $this->mailer->send($email);
    }
}
