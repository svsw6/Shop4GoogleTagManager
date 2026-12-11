<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service;

use Shop4GoogleTagManager\Struct\PluginConfig;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class ConfigService
{
    private const PREFIX = 'Shop4GoogleTagManager.config.';
    private const STD_EVENT_DEFAULT = true;

    public const DEFAULTS = [
        'active' => true,
        'debug' => false,
        'consentMode' => true,
        'dataLayerEnabled' => true,
        'enhancedEcommerce' => true,
        'checkoutTracking' => true,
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

    /** @var array<string, PluginConfig> */
    private array $configCache = [];

    /** @var array<string, array{ga4Event: string, payload: array<string, mixed>}> */
    private array $overrideCache = [];

    /** @var array<string, array<string, array{active: bool, ga4Event: string, payload: array<string, mixed>}>> */
    private array $clientEventConfigCache = [];

    public function __construct(
        private readonly SystemConfigService $systemConfigService,
        private readonly PayloadValidator $payloadValidator,
    ) {
    }

    public function getConfig(?string $salesChannelId = null): PluginConfig
    {
        return $this->configCache[$salesChannelId ?? ''] ??= $this->buildConfig($salesChannelId);
    }

    public function isStandardEventEnabled(string $event, ?string $salesChannelId = null): bool
    {
        return $this->getBool('std.' . $event, $salesChannelId, self::STD_EVENT_DEFAULT);
    }

    /**
     * @return array{ga4Event: string, payload: array<string, mixed>}
     */
    public function getStandardEventOverride(string $event, ?string $salesChannelId = null): array
    {
        $cacheKey = ($salesChannelId ?? '') . '|' . $event;

        return $this->overrideCache[$cacheKey] ??= $this->buildStandardEventOverride($event, $salesChannelId);
    }

    /**
     * @return array<string, array{active: bool, ga4Event: string, payload: array<string, mixed>}>
     */
    public function getClientEventConfig(?string $salesChannelId = null): array
    {
        return $this->clientEventConfigCache[$salesChannelId ?? ''] ??= $this->buildClientEventConfig($salesChannelId);
    }

    private function buildConfig(?string $salesChannelId): PluginConfig
    {
        return new PluginConfig(
            active: $this->getBool('active', $salesChannelId),
            containerId: $this->getPatternString('containerId', $salesChannelId),
            debug: $this->getBool('debug', $salesChannelId),
            dataLayerEnabled: $this->getBool('dataLayerEnabled', $salesChannelId),
            enhancedEcommerce: $this->getBool('enhancedEcommerce', $salesChannelId),
            checkoutTracking: $this->getBool('checkoutTracking', $salesChannelId),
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

    /**
     * @return array{ga4Event: string, payload: array<string, mixed>}
     */
    private function buildStandardEventOverride(string $event, ?string $salesChannelId): array
    {
        $value = $this->systemConfigService->get(self::PREFIX . 'stdOverride.' . $event, $salesChannelId);

        $ga4Event = is_array($value) ? trim((string) ($value['ga4Event'] ?? '')) : '';

        return [
            'ga4Event' => $this->payloadValidator->isValidGa4EventName($ga4Event) ? $ga4Event : '',
            'payload' => $this->payloadValidator->sanitizePayload(
                is_array($value) ? ($value['payload'] ?? []) : [],
            ),
        ];
    }

    /**
     * @return array<string, array{active: bool, ga4Event: string, payload: array<string, mixed>}>
     */
    private function buildClientEventConfig(?string $salesChannelId): array
    {
        $config = [];
        foreach (GtmEventCatalog::CLIENT_EVENTS as $event) {
            $override = $this->getStandardEventOverride($event, $salesChannelId);
            $config[$event] = [
                'active' => $this->isStandardEventEnabled($event, $salesChannelId),
                'ga4Event' => $override['ga4Event'] !== '' ? $override['ga4Event'] : $event,
                'payload' => $override['payload'],
            ];
        }

        return $config;
    }

    private function getBool(string $key, ?string $salesChannelId, ?bool $default = null): bool
    {
        $value = $this->systemConfigService->get(self::PREFIX . $key, $salesChannelId);
        if ($value !== null) {
            return (bool) $value;
        }

        return $default ?? self::DEFAULTS[$key] ?? throw new \LogicException(sprintf('No default for config key "%s".', $key));
    }

    private function getInt(string $key, ?string $salesChannelId): int
    {
        $default = self::INT_DEFAULTS[$key] ?? throw new \LogicException(sprintf('No int default for config key "%s".', $key));
        [$min, $max] = self::INT_LIMITS[$key];

        $value = $this->systemConfigService->get(self::PREFIX . $key, $salesChannelId);

        return max($min, min($max, is_numeric($value) ? (int) $value : $default));
    }

    private function getEnum(string $key, ?string $salesChannelId): string
    {
        [$allowed, $default] = self::ENUM_DEFAULTS[$key] ?? throw new \LogicException(sprintf('No enum default for config key "%s".', $key));

        $value = $this->systemConfigService->get(self::PREFIX . $key, $salesChannelId);

        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    private function getPatternString(string $key, ?string $salesChannelId, string $trimCharacters = ''): string
    {
        $value = rtrim(trim($this->systemConfigService->getString(self::PREFIX . $key, $salesChannelId)), $trimCharacters);

        return preg_match(self::PATTERN_FIELDS[$key], $value) === 1 ? $value : '';
    }
}
