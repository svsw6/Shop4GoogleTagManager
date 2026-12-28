<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Struct;

use Shopware\Core\Framework\Struct\Struct;

class PluginConfig extends Struct
{
    public const CONTAINER_ID_PATTERN = '/^GTM-[A-Z0-9]{1,20}$/';
    public const MEASUREMENT_ID_PATTERN = '/^G-[A-Z0-9]{4,20}$/';
    public const API_SECRET_PATTERN = '/^[A-Za-z0-9_-]{8,64}$/';
    public const SERVER_CONTAINER_URL_PATTERN = '/^https:\/\/[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+(:\d{1,5})?(\/[A-Za-z0-9._~-]+)*$/';
    public const SOURCE_SHOPWARE = 'shopware';
    public const SOURCE_CMP = 'cmp';
    public const SOURCE_NONE = 'none';
    public const SOURCES = [self::SOURCE_SHOPWARE, self::SOURCE_CMP, self::SOURCE_NONE];
    public const POSITION_HEAD = 'head';
    public const POSITION_BODY = 'body';
    public const POSITIONS = [self::POSITION_HEAD, self::POSITION_BODY];
    public const EC_OFF = 'off';
    public const EC_EMAIL = 'email';
    public const EC_FULL = 'full';
    public const EC_MODES = [self::EC_OFF, self::EC_EMAIL, self::EC_FULL];
    public const DEFAULT_WAIT_FOR_UPDATE = 500;
    public const MAX_WAIT_FOR_UPDATE = 10000;
    public const DEFAULT_COOKIE_LIFETIME = 180;
    public const MIN_COOKIE_LIFETIME = 1;
    public const MAX_COOKIE_LIFETIME = 395;
    public const GOOGLE_TAG_ORIGIN = 'https://www.googletagmanager.com';

    public function __construct(
        public readonly bool $active,
        public readonly string $containerId,
        public readonly bool $debug,
        public readonly bool $dataLayerEnabled,
        public readonly bool $remarketing,
        public readonly bool $userIdTracking,
        public readonly bool $customerTracking,
        public readonly bool $trackContactForm,
        public readonly bool $trackNewsletter,
        public readonly bool $trackCustomForms,
        public readonly string $consentSource,
        public readonly bool $consentMode,
        public readonly bool $advancedConsentMode,
        public readonly string $tagPosition,
        public readonly string $enhancedConversions,
        public readonly bool $anonymizeSearchTerm,
        public readonly int $consentWaitForUpdate,
        public readonly string $serverContainerUrl,
        public readonly int $consentCookieLifetime,
        public readonly string $measurementId,
        public readonly string $apiSecret,
        public readonly bool $serverSidePurchase,
        public readonly bool $trackRefunds,
    ) {
    }

    public function gtmOrigin(): string
    {
        return $this->serverContainerUrl !== '' ? $this->serverContainerUrl : self::GOOGLE_TAG_ORIGIN;
    }

    public function isOperational(): bool
    {
        return $this->active && $this->isValidContainerId();
    }

    public function isValidContainerId(): bool
    {
        return (bool) preg_match(self::CONTAINER_ID_PATTERN, $this->containerId);
    }

    public function isConsentManaged(): bool
    {
        return $this->consentSource !== self::SOURCE_NONE;
    }

    public function isExternalCmp(): bool
    {
        return $this->consentSource === self::SOURCE_CMP;
    }

    public function sendsConsentSignals(): bool
    {
        return $this->consentSource === self::SOURCE_SHOPWARE
            || ($this->isExternalCmp() && $this->consentMode);
    }

    public function isAdvancedConsentMode(): bool
    {
        return $this->sendsConsentSignals() && $this->advancedConsentMode;
    }

    public function autoLoadsContainer(): bool
    {
        return !$this->isConsentManaged() || $this->isAdvancedConsentMode();
    }

    public function tagInBody(): bool
    {
        return $this->tagPosition === self::POSITION_BODY;
    }

    public function enhancedConversionsEnabled(): bool
    {
        return $this->enhancedConversions !== self::EC_OFF;
    }

    public function enhancedConversionsFull(): bool
    {
        return $this->enhancedConversions === self::EC_FULL;
    }

    public function usesMarketingConsent(): bool
    {
        return $this->remarketing || $this->enhancedConversionsEnabled();
    }

    public function hasUserData(): bool
    {
        return $this->customerTracking || $this->userIdTracking || $this->enhancedConversionsEnabled();
    }

    public function tracksEvents(): bool
    {
        return $this->isOperational() && $this->dataLayerEnabled;
    }

    public function measurementProtocolReady(): bool
    {
        return $this->isOperational() && $this->measurementId !== '' && $this->apiSecret !== '';
    }

    public function sendsServerSidePurchase(): bool
    {
        return $this->measurementProtocolReady() && $this->serverSidePurchase;
    }

    public function sendsRefunds(): bool
    {
        return $this->measurementProtocolReady() && $this->trackRefunds;
    }
}
