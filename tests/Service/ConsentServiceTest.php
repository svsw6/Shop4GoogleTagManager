<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Tests\Support\BuildsConfigService;
use Symfony\Component\HttpFoundation\Request;

class ConsentServiceTest extends TestCase
{
    use BuildsConfigService;

    public function testDefaultStateIsDeniedForShopwareSource(): void
    {
        $state = $this->service(['consentSource' => 'shopware', 'remarketing' => true])->getDefaultConsentState('sc');

        static::assertSame('denied', $state['ad_storage']);
        static::assertSame('denied', $state['analytics_storage']);
        static::assertSame('denied', $state['ad_user_data']);
        static::assertSame('denied', $state['ad_personalization']);
        static::assertSame('denied', $state['personalization_storage']);
        static::assertSame('granted', $state['security_storage']);
        static::assertSame('granted', $state['functionality_storage']);
        static::assertSame(500, $state['wait_for_update']);
    }

    public function testWaitForUpdateUsesConfiguredValue(): void
    {
        $state = $this->service(['consentWaitForUpdate' => 200])->getDefaultConsentState('sc');

        static::assertSame(200, $state['wait_for_update']);
    }

    public function testDefaultStateIsDeniedForExternalCmpSource(): void
    {
        $state = $this->service(['consentSource' => 'cmp', 'remarketing' => true])->getDefaultConsentState('sc');

        static::assertSame('denied', $state['ad_storage']);
        static::assertSame('denied', $state['analytics_storage']);
        static::assertSame('denied', $state['personalization_storage']);
    }

    public function testDefaultStateIsGrantedWhenConsentIsNotManaged(): void
    {
        $state = $this->service(['consentSource' => 'none', 'remarketing' => true])->getDefaultConsentState('sc');

        static::assertSame('granted', $state['ad_storage']);
        static::assertSame('granted', $state['analytics_storage']);
        static::assertSame('granted', $state['personalization_storage']);
    }

    public function testAdSignalsStayDeniedWhenRemarketingIsDisabled(): void
    {
        $state = $this->service(['consentSource' => 'none', 'remarketing' => false])->getDefaultConsentState('sc');

        static::assertSame('denied', $state['ad_storage']);
        static::assertSame('denied', $state['ad_user_data']);
        static::assertSame('denied', $state['ad_personalization']);
        static::assertSame('denied', $state['personalization_storage']);
        static::assertSame('granted', $state['analytics_storage']);
    }

    public function testCookieMappingCoversAllPurposesWhenRemarketingIsOn(): void
    {
        $mapping = $this->service(['remarketing' => true])->getCookieConsentMapping('sc');

        static::assertCount(2, $mapping);
        static::assertSame(['analytics_storage'], $mapping[ConsentService::COOKIE_ANALYTICS]);
        static::assertEqualsCanonicalizing(
            ['ad_storage', 'ad_user_data', 'ad_personalization', 'personalization_storage'],
            $mapping[ConsentService::COOKIE_MARKETING],
        );
    }

    public function testCookieMappingOmitsMarketingWithoutRemarketingAndEnhancedConversions(): void
    {
        $mapping = $this->service(['remarketing' => false, 'enhancedConversions' => 'off'])->getCookieConsentMapping('sc');

        static::assertSame([ConsentService::COOKIE_ANALYTICS => ['analytics_storage']], $mapping);
    }

    public function testEnhancedConversionsWithoutRemarketingMapMarketingToAdUserDataOnly(): void
    {
        $mapping = $this->service(['remarketing' => false, 'enhancedConversions' => 'email'])->getCookieConsentMapping('sc');

        static::assertSame(['ad_user_data'], $mapping[ConsentService::COOKIE_MARKETING]);
        static::assertCount(2, $mapping);
    }

    public function testEnhancedConversionsWithRemarketingKeepAllAdKeysOnTheMarketingCookie(): void
    {
        $mapping = $this->service(['remarketing' => true, 'enhancedConversions' => 'full'])->getCookieConsentMapping('sc');

        static::assertCount(2, $mapping);
        static::assertContains('ad_personalization', $mapping[ConsentService::COOKIE_MARKETING]);
    }

    #[DataProvider('cookieProvider')]
    public function testGrantRequiresTheConsentCookieValueOne(?string $cookieValue, bool $expected): void
    {
        $service = $this->service(['consentSource' => 'shopware']);
        $request = $this->request($cookieValue === null ? [] : [
            ConsentService::COOKIE_ANALYTICS => $cookieValue,
            ConsentService::COOKIE_MARKETING => $cookieValue,
        ]);

        static::assertSame($expected, $service->isAnalyticsGranted($request, 'sc'));
        static::assertSame($expected, $service->isMarketingGranted($request, 'sc'));
    }

    /**
     * @return array<string, array{0: ?string, 1: bool}>
     */
    public static function cookieProvider(): array
    {
        return [
            'cookie one' => ['1', true],
            'cookie zero' => ['0', false],
            'cookie arbitrary' => ['yes', false],
            'no cookie' => [null, false],
        ];
    }

    public function testAnalyticsAndMarketingAreEvaluatedIndependently(): void
    {
        $service = $this->service(['consentSource' => 'shopware']);
        $request = $this->request([ConsentService::COOKIE_ANALYTICS => '1']);

        static::assertTrue($service->isAnalyticsGranted($request, 'sc'));
        static::assertFalse($service->isMarketingGranted($request, 'sc'));
    }

    public function testEverythingIsGrantedWhenConsentIsNotManaged(): void
    {
        $service = $this->service(['consentSource' => 'none']);

        static::assertTrue($service->isAnalyticsGranted($this->request([]), 'sc'));
        static::assertTrue($service->isMarketingGranted($this->request([]), 'sc'));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function service(array $config): ConsentService
    {
        return new ConsentService($this->configService($config));
    }

    /**
     * @param array<string, string> $cookies
     */
    private function request(array $cookies): Request
    {
        return new Request([], [], [], $cookies);
    }
}
