<?php

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\ApiCsrfSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class ApiCsrfSubscriberTest extends TestCase
{
    private function dispatch(string $method, ?string $route, ?string $header = null, int $type = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        $manager = $this->createMock(CsrfTokenManagerInterface::class);
        $manager->method('isTokenValid')->willReturnCallback(
            static fn (CsrfToken $t): bool => 'api' === $t->getId() && 'bon-jeton' === $t->getValue()
        );

        $request = Request::create('/api/quelque-chose', $method);
        if (null !== $route) {
            $request->attributes->set('_route', $route);
        }
        if (null !== $header) {
            $request->headers->set('X-CSRF-Token', $header);
        }

        $event = new RequestEvent($this->createMock(KernelInterface::class), $request, $type);
        (new ApiCsrfSubscriber($manager))->onKernelRequest($event);

        return $event;
    }

    /**
     * @dataProvider unsafeMethods
     */
    public function testUnsafeMethodsNeedAValidToken(string $method): void
    {
        self::assertSame(403, $this->dispatch($method, 'une_route')->getResponse()?->getStatusCode());
        self::assertSame(403, $this->dispatch($method, 'une_route', 'mauvais')->getResponse()?->getStatusCode());
        self::assertNull($this->dispatch($method, 'une_route', 'bon-jeton')->getResponse());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeMethods(): iterable
    {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            yield $method => [$method];
        }
    }

    /**
     * @dataProvider safeMethods
     */
    public function testSafeMethodsAreIgnored(string $method): void
    {
        self::assertNull($this->dispatch($method, 'une_route')->getResponse());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function safeMethods(): iterable
    {
        foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
            yield $method => [$method];
        }
    }

    public function testExemptAndUnroutedRequestsAreIgnored(): void
    {
        self::assertNull($this->dispatch('POST', 'helloasso_webhook')->getResponse());
        self::assertNull($this->dispatch('POST', 'app_login')->getResponse());
        self::assertNull($this->dispatch('POST', null)->getResponse());
        self::assertNull($this->dispatch('POST', '_wdt')->getResponse());
    }

    public function testSubRequestsAreIgnored(): void
    {
        self::assertNull($this->dispatch('POST', 'une_route', null, HttpKernelInterface::SUB_REQUEST)->getResponse());
    }
}
