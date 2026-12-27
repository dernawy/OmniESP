<?php

declare(strict_types=1);

namespace App\Tests\Modules\Security\Unit\Infrastructure\Http;

use App\Modules\Security\Infrastructure\Http\SecurityHeadersSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class SecurityHeadersSubscriberTest extends TestCase
{
    private SecurityHeadersSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->subscriber = new SecurityHeadersSubscriber();
    }

    public function testItAddsAllSecurityHeadersToMainResponse(): void
    {
        $response = new Response();

        $event = $this->createResponseEvent(
            $response,
            HttpKernelInterface::MAIN_REQUEST
        );

        $this->subscriber->onKernelResponse($event);

        self::assertSame(
            'nosniff',
            $response->headers->get('X-Content-Type-Options')
        );

        self::assertSame(
            'DENY',
            $response->headers->get('X-Frame-Options')
        );

        self::assertSame(
            'strict-origin-when-cross-origin',
            $response->headers->get('Referrer-Policy')
        );

        self::assertSame(
            'camera=(), microphone=(), geolocation=()',
            $response->headers->get('Permissions-Policy')
        );

        self::assertSame(
            'same-origin',
            $response->headers->get('Cross-Origin-Opener-Policy')
        );
    }

    public function testItDoesNotModifySubRequestResponse(): void
    {
        $response = new Response();

        $event = $this->createResponseEvent(
            $response,
            HttpKernelInterface::SUB_REQUEST
        );

        $this->subscriber->onKernelResponse($event);

        self::assertNull(
            $response->headers->get('X-Content-Type-Options')
        );

        self::assertNull(
            $response->headers->get('X-Frame-Options')
        );

        self::assertNull(
            $response->headers->get('Referrer-Policy')
        );

        self::assertNull(
            $response->headers->get('Permissions-Policy')
        );

        self::assertNull(
            $response->headers->get('Cross-Origin-Opener-Policy')
        );
    }

    public function testItSubscribesToKernelResponseEvent(): void
    {
        self::assertSame(
            [
                'kernel.response' => [
                    'onKernelResponse',
                    -10,
                ],
            ],
            SecurityHeadersSubscriber::getSubscribedEvents()
        );
    }

    private function createResponseEvent(
        Response $response,
        int $requestType
    ): ResponseEvent {
        $kernel = $this->createMock(HttpKernelInterface::class);

        return new ResponseEvent(
            $kernel,
            Request::create('/test'),
            $requestType,
            $response
        );
    }
}
