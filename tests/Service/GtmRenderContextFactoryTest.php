<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Service\CustomEventService;
use Shop4GoogleTagManager\Service\DataLayerService;
use Shop4GoogleTagManager\Service\EnhancedConversionBuilder;
use Shop4GoogleTagManager\Service\GtmRenderContextFactory;
use Shop4GoogleTagManager\Service\PendingEventStore;
use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shop4GoogleTagManager\Subscriber\ProductPageSubscriber;
use Shop4GoogleTagManager\Tests\Support\BuildsConfigService;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\Request;

class GtmRenderContextFactoryTest extends TestCase
{
    use BuildsConfigService;
    use BuildsContexts;

    public function testConsentDefaultStaysDeniedEvenWithConsentCookies(): void
    {
        $request = $this->request();
        $request->cookies->set(ConsentService::COOKIE_ANALYTICS, '1');
        $request->cookies->set(ConsentService::COOKIE_MARKETING, '1');

        $params = $this->factory()->build($this->salesChannelContext(), $request);

        static::assertSame('denied', $params['s4gtmConsentDefault']['analytics_storage']);
        static::assertSame('denied', $params['s4gtmConsentDefault']['ad_storage']);
    }

    public function testConsentDefaultStaysDeniedOnNoStoreRoutes(): void
    {
        $request = $this->request(noStore: true);
        $request->cookies->set(ConsentService::COOKIE_ANALYTICS, '1');

        $params = $this->factory()->build($this->salesChannelContext(), $request);

        static::assertSame('denied', $params['s4gtmConsentDefault']['analytics_storage']);
        static::assertSame(500, $params['s4gtmConsentDefault']['wait_for_update']);
    }

    public function testRemovedServerSideConsentParametersAreNotExposed(): void
    {
        $params = $this->factory()->build($this->salesChannelContext(), $this->request());

        static::assertArrayNotHasKey('s4gtmContainerLoaded', $params);
        static::assertArrayNotHasKey('s4gtmHasUserData', $params);
        static::assertArrayNotHasKey('s4gtmEnhancedConversionsCookie', $params);
    }

    public function testStaticParametersAreExposed(): void
    {
        $params = $this->factory()->build($this->salesChannelContext(), $this->request());

        static::assertSame(ProductPageSubscriber::MAX_LIST_ITEMS, $params['s4gtmListMaxItems']);
        static::assertSame(PendingEventStore::FLAG_COOKIE, $params['s4gtmPendingCookie']);
        static::assertSame('01900000000000000000000000000002', $params['s4gtmNavigationCategoryId']);
        static::assertSame('GTM-ABC123', $params['s4gtmConfig']->containerId);
        static::assertSame('guest', $params['s4gtmBaseDataLayer']['user']['loginStatus']);
    }

    public function testPendingEventsAreReportedOnUncacheableStorefrontRequests(): void
    {
        $params = $this->factory(hasPending: true)->build($this->salesChannelContext(), $this->request());

        static::assertTrue($params['s4gtmHasPendingEvents']);
    }

    public function testPendingEventsAreNeverReportedOnCacheableRequests(): void
    {
        $request = $this->request();
        $request->attributes->set(PlatformRequest::ATTRIBUTE_HTTP_CACHE, true);

        $params = $this->factory(hasPending: true)->build($this->salesChannelContext(), $request);

        static::assertFalse($params['s4gtmHasPendingEvents']);
    }

    public function testPendingEventsAreNotReportedForXhrRequestsAndErrorViews(): void
    {
        $xhr = $this->request();
        $xhr->headers->set('X-Requested-With', 'XMLHttpRequest');

        $factory = $this->factory(hasPending: true);

        static::assertFalse($factory->build($this->salesChannelContext(), $xhr)['s4gtmHasPendingEvents']);
        static::assertFalse(
            $factory->build($this->salesChannelContext(), $this->request(), '@Storefront/storefront/page/error/error-404.html.twig')['s4gtmHasPendingEvents'],
        );
    }

    public function testPendingEventsAreNotReportedWhenTheDataLayerIsDisabled(): void
    {
        $params = $this->factory(['dataLayerEnabled' => false], hasPending: true)->build($this->salesChannelContext(), $this->request());

        static::assertFalse($params['s4gtmHasPendingEvents']);
    }

    public function testGlobalEventsAreSerializedAndSkippedForXhr(): void
    {
        $factory = $this->factory(globalEvents: [new DataLayerEvent('promo', ['a' => 1])]);

        static::assertSame(
            [['event' => 'promo', 'a' => 1]],
            $factory->build($this->salesChannelContext(), $this->request())['s4gtmGlobalEvents'],
        );

        $xhr = $this->request();
        $xhr->headers->set('X-Requested-With', 'XMLHttpRequest');
        static::assertSame([], $factory->build($this->salesChannelContext(), $xhr)['s4gtmGlobalEvents']);
    }

    public function testOnlyWellFormedCspNoncesAreExposed(): void
    {
        $valid = $this->request();
        $valid->attributes->set('csp_nonce', 'abcDEF123+/=');
        $invalid = $this->request();
        $invalid->attributes->set('csp_nonce', '"><script>');

        $factory = $this->factory();

        static::assertSame('abcDEF123+/=', $factory->build($this->salesChannelContext(), $valid)['s4gtmCspNonce']);
        static::assertSame('', $factory->build($this->salesChannelContext(), $invalid)['s4gtmCspNonce']);
        static::assertSame('', $factory->build($this->salesChannelContext(), $this->request())['s4gtmCspNonce']);
    }

    /**
     * @param array<string, mixed> $config
     * @param list<DataLayerEvent> $globalEvents
     */
    private function factory(array $config = [], bool $hasPending = false, array $globalEvents = []): GtmRenderContextFactory
    {
        $configService = $this->configService($config);

        $customEvents = $this->createMock(CustomEventService::class);
        $customEvents->method('getEventsForContext')->willReturn($globalEvents);

        $pending = $this->createMock(PendingEventStore::class);
        $pending->method('hasPending')->willReturn($hasPending);

        return new GtmRenderContextFactory(
            $configService,
            new ConsentService($configService),
            new DataLayerService($configService, new EnhancedConversionBuilder()),
            $customEvents,
            $pending,
        );
    }

    private function request(bool $noStore = false): Request
    {
        $request = Request::create('https://shop.example/');
        $request->attributes->set('_route', 'frontend.home.page');

        if ($noStore) {
            $request->attributes->set(PlatformRequest::ATTRIBUTE_NO_STORE, true);
        }

        return $request;
    }
}
