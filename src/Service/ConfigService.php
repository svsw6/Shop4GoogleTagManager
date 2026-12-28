<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service;

use Shop4GoogleTagManager\Struct\PluginConfig;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class ConfigService
{
    private const PREFIX = 'Shop4GoogleTagManager.config.';

    public const CLIENT_EVENTS = [
        'add_to_cart',
        'remove_from_cart',
        'view_cart',
        'view_item_list',
        'select_item',
        'add_to_wishlist',
        'view_promotion',
        'select_promotion',
        'share',
    ];

    public const DEFAULTS = [
        'active' => true,
        'debug' => false,
        'consentMode' => true,
        'dataLayerEnabled' => true,
        'remarketing' => true,
        'userIdTracking' => false,
        'customerTracking' => true,
        'trackContactForm' => false,
        'trackNewsletter' => true,
        'trackCustomForms' => false,
        'anonymizeSearchTerm' => false,
        'advancedConsentMode' => false,
        'serverSidePurchase' => false,
        'trackRefunds' => false,
    ];

    public const INT_DEFAULTS = [
        'consentWaitForUpdate' => PluginConfig::DEFAULT_WAIT_FOR_UPDATE,
        'consentCookieLifetime' => PluginConfig::DEFAULT_COOKIE_LIFETIME,
    ];

    public const INT_LIMITS = [
        'consentWaitForUpdate' => [0, PluginConfig::MAX_WAIT_FOR_UPDATE],
        'consentCookieLifetime' => [PluginConfig::MIN_COOKIE_LIFETIME, PluginConfig::MAX_COOKIE_LIFETIME],
    ];

    public const ENUM_DEFAULTS = [
        'consentSource' => [PluginConfig::SOURCES, PluginConfig::SOURCE_SHOPWARE],
        'tagPosition' => [PluginConfig::POSITIONS, PluginConfig::POSITION_HEAD],
        'enhancedConversions' => [PluginConfig::EC_MODES, PluginConfig::EC_OFF],
    ];

    public const PATTERN_FIELDS = [
        'containerId' => PluginConfig::CONTAINER_ID_PATTERN,
        'serverContainerUrl' => PluginConfig::SERVER_CONTAINER_URL_PATTERN,
        'measurementId' => PluginConfig::MEASUREMENT_ID_PATTERN,
        'apiSecret' => PluginConfig::API_SECRET_PATTERN,
    ];

    public function __construct(
        private readonly SystemConfigService $systemConfigService,
    ) {
    }

    public function getConfig(?string $salesChannelId = null): PluginConfig
    {
        return new PluginConfig(
            active: $this->getBool('active', $salesChannelId),
            containerId: $this->getPatternString('containerId', $salesChannelId),
            debug: $this->getBool('debug', $salesChannelId),
            dataLayerEnabled: $this->getBool('dataLayerEnabled', $salesChannelId),
            remarketing: $this->getBool('remarketing', $salesChannelId),
            userIdTracking: $this->getBool('userIdTracking', $salesChannelId),
            customerTracking: $this->getBool('customerTracking', $salesChannelId),
            trackContactForm: $this->getBool('trackContactForm', $salesChannelId),
            trackNewsletter: $this->getBool('trackNewsletter', $salesChannelId),
            trackCustomForms: $this->getBool('trackCustomForms', $salesChannelId),
            consentSource: $this->getEnum('consentSource', $salesChannelId),
            consentMode: $this->getBool('consentMode', $salesChannelId),
            advancedConsentMode: $this->getBool('advancedConsentMode', $salesChannelId),
            tagPosition: $this->getEnum('tagPosition', $salesChannelId),
            enhancedConversions: $this->getEnum('enhancedConversions', $salesChannelId),
            anonymizeSearchTerm: $this->getBool('anonymizeSearchTerm', $salesChannelId),
            consentWaitForUpdate: $this->getInt('consentWaitForUpdate', $salesChannelId),
            serverContainerUrl: rtrim($this->getPatternString('serverContainerUrl', $salesChannelId, '/'), '/'),
            consentCookieLifetime: $this->getInt('consentCookieLifetime', $salesChannelId),
            measurementId: $this->getPatternString('measurementId', $salesChannelId),
            apiSecret: $this->getPatternString('apiSecret', $salesChannelId),
            serverSidePurchase: $this->getBool('serverSidePurchase', $salesChannelId),
            trackRefunds: $this->getBool('trackRefunds', $salesChannelId),
        );
    }

    public function isStandardEventEnabled(string $event, ?string $salesChannelId = null): bool
    {
        return (bool) ($this->systemConfigService->get(self::PREFIX . 'std.' . $event, $salesChannelId) ?? true);
    }

    public function getClientEvents(?string $salesChannelId = null): array
    {
        $events = [];
        foreach (self::CLIENT_EVENTS as $event) {
            $events[$event] = $this->isStandardEventEnabled($event, $salesChannelId);
        }

        return $events;
    }

    private function getBool(string $key, ?string $salesChannelId): bool
    {
        return (bool) ($this->systemConfigService->get(self::PREFIX . $key, $salesChannelId) ?? self::DEFAULTS[$key]);
    }

    private function getInt(string $key, ?string $salesChannelId): int
    {
        $default = self::INT_DEFAULTS[$key];
        [$min, $max] = self::INT_LIMITS[$key];

        $value = $this->systemConfigService->get(self::PREFIX . $key, $salesChannelId);

        return max($min, min($max, is_numeric($value) ? (int) $value : $default));
    }

    private function getEnum(string $key, ?string $salesChannelId): string
    {
        [$allowed, $default] = self::ENUM_DEFAULTS[$key];

        $value = $this->systemConfigService->get(self::PREFIX . $key, $salesChannelId);

        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    private function getPatternString(string $key, ?string $salesChannelId, string $trimCharacters = ''): string
    {
        $value = rtrim(trim($this->systemConfigService->getString(self::PREFIX . $key, $salesChannelId)), $trimCharacters);

        return preg_match(self::PATTERN_FIELDS[$key], $value) === 1 ? $value : '';
    }
}
