<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Subscriber;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Service\PendingEventStore;
use Shop4GoogleTagManager\Subscriber\PendingEventCookieSubscriber;
use Shop4GoogleTagManager\Tests\Support\BuildsConfigService;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class PendingEventCookieSubscriberTest extends TestCase
{
    use BuildsConfigService;

    public function testSetsReadableCookieWhenEventsAreQueuedAndAnalyticsIsGranted(): void
    {
        $cookie = $this->findCookie($this->dispatch($this->request(analytics: true), hasPending: true));

        static::assertNotNull($cookie);
        static::assertSame('1', $cookie->getValue());
        static::assertFalse($cookie->isHttpOnly());
    }

    public function testSetsNoCookieWithoutAnalyticsConsent(): void
    {
        static::assertNull($this->findCookie($this->dispatch($this->request(analytics: false), hasPending: true)));
    }

    public function testSetsCookieWithoutConsentWhenConsentIsNotManaged(): void
    {
        $response = $this->dispatch($this->request(analytics: false), hasPending: true, config: ['consentSource' => 'none']);

        static::assertNotNull($this->findCookie($response));
    }

    public function testClearsCookieWhenQueueIsEmpty(): void
    {
        $request = $this->request(analytics: true);
        $request->cookies->set(PendingEventStore::FLAG_COOKIE, '1');

        $cookie = $this->findCookie($this->dispatch($request, hasPending: false));

        static::assertNotNull($cookie);
        static::assertSame('', $cookie->getValue());
    }

    public function testClearsCookieWhenConsentWasWithdrawn(): void
    {
        $request = $this->request(analytics: false);
        $request->cookies->set(PendingEventStore::FLAG_COOKIE, '1');

        $cookie = $this->findCookie($this->dispatch($request, hasPending: true));

        static::assertNotNull($cookie);
        static::assertSame('', $cookie->getValue());
    }

    public function testDoesNothingWhenStateAlreadyMatches(): void
    {
        $flagged = $this->request(analytics: true);
        $flagged->cookies->set(PendingEventStore::FLAG_COOKIE, '1');

        static::assertNull($this->findCookie($this->dispatch($flagged, hasPending: true)));
        static::assertNull($this->findCookie($this->dispatch($this->request(analytics: true), hasPending: false)));
    }

    public function testSkipsCacheableRoutes(): void
    {
        $request = $this->request(analytics: true);
        $request->attributes->set(PlatformRequest::ATTRIBUTE_HTTP_CACHE, true);

        static::assertNull($this->findCookie($this->dispatch($request, hasPending: true)));
    }

    public function testActsOnRoutesThatExplicitlyDisableTheCache(): void
    {
        $request = $this->request(analytics: true);
        $request->attributes->set(PlatformRequest::ATTRIBUTE_HTTP_CACHE, false);

        static::assertNotNull($this->findCookie($this->dispatch($request, hasPending: true)));
    }

    public function testIgnoresNonStorefrontRequests(): void
    {
        $request = $this->request(analytics: true);
        $request->attributes->set(PlatformRequest::ATTRIBUTE_ROUTE_SCOPE, ['api']);

        static::assertNull($this->findCookie($this->dispatch($request, hasPending: true)));
    }

    public function testIgnoresSubRequests(): void
    {
        $response = new Response();

        $this->subscriber(true)->onResponse(new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $this->request(analytics: true),
            HttpKernelInterface::SUB_REQUEST,
            $response,
        ));

        static::assertNull($this->findCookie($response));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function dispatch(Request $request, bool $hasPending, array $config = []): Response
    {
        $response = new Response();

        $this->subscriber($hasPending, $config)->onResponse(new ResponseEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
            $response,
        ));

        return $response;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function subscriber(bool $hasPending, array $config = []): PendingEventCookieSubscriber
    {
        $store = $this->createMock(PendingEventStore::class);
        $store->method('hasPending')->willReturn($hasPending);

        return new PendingEventCookieSubscriber($store, new ConsentService($this->configService($config)));
    }

    private function request(bool $analytics): Request
    {
        $request = Request::create('https://shop.example/account');
        $request->attributes->set(PlatformRequest::ATTRIBUTE_ROUTE_SCOPE, ['storefront']);
        if ($analytics) {
            $request->cookies->set(ConsentService::COOKIE_ANALYTICS, '1');
        }

        return $request;
    }

    private function findCookie(Response $response): ?Cookie
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === PendingEventStore::FLAG_COOKIE) {
                return $cookie;
            }
        }

        return null;
    }
}
