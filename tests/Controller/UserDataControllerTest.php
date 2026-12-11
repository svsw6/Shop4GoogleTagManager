<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Controller;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Controller\UserDataController;
use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Service\DataLayerService;
use Shop4GoogleTagManager\Service\PendingEventStore;
use Shop4GoogleTagManager\Tests\Support\BuildsConfigService;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

class UserDataControllerTest extends TestCase
{
    use BuildsConfigService;
    use BuildsContexts;

    public function testReturnsUserDataWithNoStoreHeaders(): void
    {
        $dataLayer = $this->dataLayer(['userId' => 'cust-1', 'isGuest' => false]);

        $response = $this->controller($dataLayer)->userData($this->request(analytics: true), $this->salesChannelContext());

        static::assertSame('{"user":{"userId":"cust-1","isGuest":false}}', $response->getContent());
        $this->assertNoStore($response);
    }

    public function testReturnsEmptyObjectWhenNotOperational(): void
    {
        $dataLayer = $this->createMock(DataLayerService::class);
        $dataLayer->expects(static::never())->method('buildUserData');
        $dataLayer->expects(static::never())->method('buildEnhancedConversionData');

        $response = $this->controller($dataLayer, ['active' => false])
            ->userData($this->request(analytics: true, marketing: true), $this->salesChannelContext());

        static::assertSame('{"user":{}}', $response->getContent());
    }

    public function testReturnsEmptyObjectWhenNoUserData(): void
    {
        $response = $this->controller($this->dataLayer([]))->userData($this->request(analytics: true), $this->salesChannelContext());

        static::assertSame('{"user":{}}', $response->getContent());
    }

    public function testBuildsNoUserDataWithoutAnalyticsConsent(): void
    {
        $dataLayer = $this->createMock(DataLayerService::class);
        $dataLayer->expects(static::never())->method('buildUserData');

        $response = $this->controller($dataLayer)->userData($this->request(analytics: false), $this->salesChannelContext());

        static::assertSame('{"user":{}}', $response->getContent());
    }

    public function testEnhancedConversionDependsOnTheMarketingCookie(): void
    {
        $dataLayer = $this->dataLayer([], ['sha256_email_address' => 'abc']);
        $controller = $this->controller($dataLayer, ['enhancedConversions' => 'email']);

        $withMarketing = $controller->userData($this->request(analytics: false, marketing: true), $this->salesChannelContext());
        $withoutMarketing = $controller->userData($this->request(analytics: true, marketing: false), $this->salesChannelContext());

        static::assertSame('{"user":{},"enhancedConversion":{"sha256_email_address":"abc"}}', $withMarketing->getContent());
        static::assertSame('{"user":{}}', $withoutMarketing->getContent());
    }

    public function testPendingEventsDrainsQueueWithNoStoreHeaders(): void
    {
        $pendingStore = $this->createMock(PendingEventStore::class);
        $pendingStore->expects(static::once())->method('pull')->willReturn([['event' => 'login', 'method' => 'shopware']]);

        $response = $this->controller(null, [], $pendingStore)->pendingEvents($this->xhrRequest(), $this->salesChannelContext());

        static::assertSame('{"events":[{"event":"login","method":"shopware"}]}', $response->getContent());
        $this->assertNoStore($response);
    }

    public function testPendingEventsKeepsQueueWhenEventTrackingIsOff(): void
    {
        $pendingStore = $this->createMock(PendingEventStore::class);
        $pendingStore->expects(static::never())->method('pull');

        $inactive = $this->controller(null, ['active' => false], $pendingStore);
        $noDataLayer = $this->controller(null, ['dataLayerEnabled' => false], $pendingStore);

        static::assertSame('{"events":[]}', $inactive->pendingEvents($this->xhrRequest(), $this->salesChannelContext())->getContent());
        static::assertSame('{"events":[]}', $noDataLayer->pendingEvents($this->xhrRequest(), $this->salesChannelContext())->getContent());
    }

    public function testPendingEventsIgnoresRequestsWithoutXhrHeader(): void
    {
        $pendingStore = $this->createMock(PendingEventStore::class);
        $pendingStore->expects(static::never())->method('pull');

        $response = $this->controller(null, [], $pendingStore)->pendingEvents(new Request(), $this->salesChannelContext());

        static::assertSame('{"events":[]}', $response->getContent());
        $this->assertNoStore($response);
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, mixed> $enhancedConversion
     */
    private function dataLayer(array $user, array $enhancedConversion = []): DataLayerService
    {
        $dataLayer = $this->createMock(DataLayerService::class);
        $dataLayer->method('buildUserData')->willReturn($user);
        $dataLayer->method('buildEnhancedConversionData')->willReturn($enhancedConversion);

        return $dataLayer;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function controller(?DataLayerService $dataLayer = null, array $config = [], ?PendingEventStore $pendingStore = null): UserDataController
    {
        $configService = $this->configService($config);

        return new UserDataController(
            $configService,
            new ConsentService($configService),
            $dataLayer ?? $this->createMock(DataLayerService::class),
            $pendingStore ?? $this->createMock(PendingEventStore::class),
        );
    }

    private function request(bool $analytics, bool $marketing = false): Request
    {
        $cookies = [];
        if ($analytics) {
            $cookies[ConsentService::COOKIE_ANALYTICS] = '1';
        }
        if ($marketing) {
            $cookies[ConsentService::COOKIE_MARKETING] = '1';
        }

        return new Request([], [], [], $cookies);
    }

    private function xhrRequest(): Request
    {
        return new Request([], [], [], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }

    private function assertNoStore(JsonResponse $response): void
    {
        $cacheControl = (string) $response->headers->get('Cache-Control');

        static::assertStringContainsString('no-store', $cacheControl);
        static::assertStringContainsString('private', $cacheControl);
    }
}
