<?php

declare(strict_types=1);

namespace App\Modules\Security\Infrastructure\Http;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Adds defensive HTTP security headers to application responses.
 */
final class SecurityHeadersSubscriber implements EventSubscriberInterface
{
    /**
     * Adds security headers before the response is sent.
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $response = $event->getResponse();
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
    }

    /**
     * Returns the subscribed kernel events.
     *
     * @return array<string, array<int, int>>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => ['onKernelResponse', -10],
        ];
    }
}
