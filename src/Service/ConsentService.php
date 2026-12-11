<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service;

use Symfony\Component\HttpFoundation\Request;

class ConsentService
{
    public const COOKIE_ANALYTICS = 's4gtm-analytics';
    public const COOKIE_MARKETING = 's4gtm-marketing';
    public const GRANTED_VALUE = '1';

    private const REMARKETING_KEYS = ['ad_storage', 'ad_user_data', 'ad_personalization', 'personalization_storage'];
    private const ENHANCED_CONVERSION_KEYS = ['ad_user_data'];

    public function __construct(
        private readonly ConfigService $configService,
    ) {
    }

    /**
     * @return array<string, string|int>
     */
    public function getDefaultConsentState(?string $salesChannelId = null): array
    {
        $config = $this->configService->getConfig($salesChannelId);
        $base = $config->isConsentManaged() ? 'denied' : 'granted';
        $adBase = $config->remarketing ? $base : 'denied';

        return [
            'ad_storage' => $adBase,
            'ad_user_data' => $adBase,
            'ad_personalization' => $adBase,
            'analytics_storage' => $base,
            'personalization_storage' => $adBase,
            'functionality_storage' => 'granted',
            'security_storage' => 'granted',
            'wait_for_update' => $config->consentWaitForUpdate,
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public function getCookieConsentMapping(?string $salesChannelId = null): array
    {
        $config = $this->configService->getConfig($salesChannelId);

        $mapping = [self::COOKIE_ANALYTICS => ['analytics_storage']];

        if ($config->usesMarketingConsent()) {
            $mapping[self::COOKIE_MARKETING] = $config->remarketing
                ? self::REMARKETING_KEYS
                : self::ENHANCED_CONVERSION_KEYS;
        }

        return $mapping;
    }

    public function isAnalyticsGranted(Request $request, ?string $salesChannelId = null): bool
    {
        return $this->isGranted($request, self::COOKIE_ANALYTICS, $salesChannelId);
    }

    public function isMarketingGranted(Request $request, ?string $salesChannelId = null): bool
    {
        return $this->isGranted($request, self::COOKIE_MARKETING, $salesChannelId);
    }

    private function isGranted(Request $request, string $cookie, ?string $salesChannelId): bool
    {
        if (!$this->configService->getConfig($salesChannelId)->isConsentManaged()) {
            return true;
        }

        return $request->cookies->get($cookie) === self::GRANTED_VALUE;
    }
}
