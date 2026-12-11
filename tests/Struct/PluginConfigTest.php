<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Struct;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Struct\PluginConfig;
use Shop4GoogleTagManager\Tests\Support\PluginConfigFactory;

class PluginConfigTest extends TestCase
{
    #[DataProvider('containerIdProvider')]
    public function testIsValidContainerId(string $containerId, bool $expected): void
    {
        $config = $this->createConfig(active: true, containerId: $containerId);

        static::assertSame($expected, $config->isValidContainerId());
    }

    public function testIsOperationalRequiresActiveAndValidContainer(): void
    {
        static::assertTrue($this->createConfig(true, 'GTM-ABC123')->isOperational());
        static::assertFalse($this->createConfig(false, 'GTM-ABC123')->isOperational());
        static::assertFalse($this->createConfig(true, '')->isOperational());
        static::assertFalse($this->createConfig(true, 'INVALID')->isOperational());
    }

    #[DataProvider('consentManagedProvider')]
    public function testIsConsentManaged(string $consentSource, bool $expected): void
    {
        $config = $this->createConfig(active: true, containerId: 'GTM-ABC123', consentSource: $consentSource);

        static::assertSame($expected, $config->isConsentManaged());
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function consentManagedProvider(): array
    {
        return [
            'shopware-banner' => ['shopware', true],
            'externer cmp' => ['cmp', true],
            'keine cookies' => ['none', false],
        ];
    }

    public function testIsExternalCmpOnlyForCmpSource(): void
    {
        static::assertTrue($this->createConfig(true, 'GTM-ABC123', consentSource: 'cmp')->isExternalCmp());
        static::assertFalse($this->createConfig(true, 'GTM-ABC123', consentSource: 'shopware')->isExternalCmp());
        static::assertFalse($this->createConfig(true, 'GTM-ABC123', consentSource: 'none')->isExternalCmp());
    }

    #[DataProvider('advancedConsentProvider')]
    public function testAdvancedConsentModeAndAutoLoad(
        string $consentSource,
        bool $consentMode,
        bool $advancedConsentMode,
        bool $expectedAdvanced,
        bool $expectedAutoLoad,
    ): void {
        $config = $this->createConfig(
            active: true,
            containerId: 'GTM-ABC123',
            consentSource: $consentSource,
            consentMode: $consentMode,
            advancedConsentMode: $advancedConsentMode,
        );

        static::assertSame($expectedAdvanced, $config->isAdvancedConsentMode());
        static::assertSame($expectedAutoLoad, $config->autoLoadsContainer());
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool, 4: bool}>
     */
    public static function advancedConsentProvider(): array
    {
        return [
            'shopware advanced wirksam' => ['shopware', true, true, true, true],
            'shopware ohne advanced blockiert' => ['shopware', true, false, false, false],
            'shopware advanced ignores consent mode switch' => ['shopware', false, true, true, true],
            'cmp advanced without consent mode' => ['cmp', false, true, false, false],
            'cmp advanced wirksam' => ['cmp', true, true, true, true],
            'keine cookies laedt sofort' => ['none', true, true, false, true],
        ];
    }

    #[DataProvider('sendsSignalsProvider')]
    public function testSendsConsentSignals(string $consentSource, bool $consentMode, bool $expected): void
    {
        $config = $this->createConfig(
            active: true,
            containerId: 'GTM-ABC123',
            consentSource: $consentSource,
            consentMode: $consentMode,
        );

        static::assertSame($expected, $config->sendsConsentSignals());
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function sendsSignalsProvider(): array
    {
        return [
            'verwaltet + consent mode' => ['shopware', true, true],
            'shopware ignores consent mode switch' => ['shopware', false, true],
            'cmp with consent mode' => ['cmp', true, true],
            'cmp without consent mode' => ['cmp', false, false],
            'keine cookies sendet nie signale' => ['none', true, false],
        ];
    }

    public function testTagPositionHelpers(): void
    {
        $head = $this->createConfig(true, 'GTM-ABC123', tagPosition: 'head');
        static::assertTrue($head->tagInHead());
        static::assertFalse($head->tagInBody());

        $body = $this->createConfig(true, 'GTM-ABC123', tagPosition: 'body');
        static::assertTrue($body->tagInBody());
        static::assertFalse($body->tagInHead());
    }

    public function testEnhancedConversionsHelpers(): void
    {
        static::assertFalse($this->createConfig(true, 'GTM-ABC123', enhancedConversions: 'off')->enhancedConversionsEnabled());
        static::assertTrue($this->createConfig(true, 'GTM-ABC123', enhancedConversions: 'email')->enhancedConversionsEnabled());

        static::assertFalse($this->createConfig(true, 'GTM-ABC123', enhancedConversions: 'email')->enhancedConversionsFull());
        static::assertTrue($this->createConfig(true, 'GTM-ABC123', enhancedConversions: 'full')->enhancedConversionsFull());
    }

    public function testUsesMarketingConsentForRemarketingOrEnhancedConversions(): void
    {
        static::assertFalse(PluginConfigFactory::create()->usesMarketingConsent());
        static::assertTrue(PluginConfigFactory::create(['remarketing' => true])->usesMarketingConsent());
        static::assertTrue(PluginConfigFactory::create(['enhancedConversions' => 'email'])->usesMarketingConsent());
    }

    public function testHasUserDataForAnyOfTheIdentifyingFeatures(): void
    {
        $none = ['customerTracking' => false, 'userIdTracking' => false, 'enhancedConversions' => 'off'];

        static::assertFalse(PluginConfigFactory::create($none)->hasUserData());
        static::assertTrue(PluginConfigFactory::create([...$none, 'customerTracking' => true])->hasUserData());
        static::assertTrue(PluginConfigFactory::create([...$none, 'userIdTracking' => true])->hasUserData());
        static::assertTrue(PluginConfigFactory::create([...$none, 'enhancedConversions' => 'full'])->hasUserData());
    }

    public function testTracksEventsNeedsOperationalPluginAndDataLayer(): void
    {
        static::assertTrue(PluginConfigFactory::create()->tracksEvents());
        static::assertFalse(PluginConfigFactory::create(['dataLayerEnabled' => false])->tracksEvents());
        static::assertFalse(PluginConfigFactory::create(['active' => false])->tracksEvents());
        static::assertFalse(PluginConfigFactory::create(['containerId' => ''])->tracksEvents());
    }

    public function testMeasurementProtocolNeedsIdAndSecretOnAnOperationalPlugin(): void
    {
        $ready = ['measurementId' => 'G-ABCD1234', 'apiSecret' => 'secret-value'];

        static::assertTrue(PluginConfigFactory::create($ready)->measurementProtocolReady());
        static::assertFalse(PluginConfigFactory::create([...$ready, 'measurementId' => ''])->measurementProtocolReady());
        static::assertFalse(PluginConfigFactory::create([...$ready, 'apiSecret' => ''])->measurementProtocolReady());
        static::assertFalse(PluginConfigFactory::create([...$ready, 'active' => false])->measurementProtocolReady());
    }

    public function testServerSideFeaturesNeedTheirOwnSwitchAndAReadyMeasurementProtocol(): void
    {
        $ready = ['measurementId' => 'G-ABCD1234', 'apiSecret' => 'secret-value'];

        $off = PluginConfigFactory::create($ready);
        static::assertFalse($off->sendsServerSidePurchase());
        static::assertFalse($off->sendsRefunds());

        $on = PluginConfigFactory::create([...$ready, 'serverSidePurchase' => true, 'trackRefunds' => true]);
        static::assertTrue($on->sendsServerSidePurchase());
        static::assertTrue($on->sendsRefunds());

        $notReady = PluginConfigFactory::create(['serverSidePurchase' => true, 'trackRefunds' => true]);
        static::assertFalse($notReady->sendsServerSidePurchase());
        static::assertFalse($notReady->sendsRefunds());
    }

    public function testCookieLifetimeDefaultsToOneHundredEightyDays(): void
    {
        static::assertSame(180, PluginConfigFactory::create()->consentCookieLifetime);
    }

    public static function containerIdProvider(): array
    {
        return [
            'gueltig' => ['GTM-ABC123', true],
            'gueltig nur buchstaben' => ['GTM-ABCDEF', true],
            'maximale laenge' => ['GTM-' . str_repeat('A', 20), true],
            'leer' => ['', false],
            'falscher prefix' => ['GA-123456', false],
            'kleinbuchstaben' => ['GTM-abc123', false],
            'ohne prefix' => ['ABC123', false],
            'zu lang verworfen' => ['GTM-' . str_repeat('A', 21), false],
        ];
    }

    private function createConfig(
        bool $active,
        string $containerId,
        string $consentSource = 'shopware',
        bool $consentMode = true,
        bool $advancedConsentMode = false,
        string $tagPosition = 'head',
        string $enhancedConversions = 'off',
    ): PluginConfig {
        return new PluginConfig(
            active: $active,
            containerId: $containerId,
            debug: false,
            dataLayerEnabled: true,
            enhancedEcommerce: true,
            checkoutTracking: true,
            remarketing: false,
            userIdTracking: false,
            customerTracking: true,
            trackContactForm: false,
            trackNewsletter: true,
            trackCustomForms: false,
            consentSource: $consentSource,
            consentMode: $consentMode,
            advancedConsentMode: $advancedConsentMode,
            tagPosition: $tagPosition,
            enhancedConversions: $enhancedConversions,
        );
    }
}
