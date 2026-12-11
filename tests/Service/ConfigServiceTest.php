<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\PayloadValidator;
use Shopware\Core\System\SystemConfig\SystemConfigService;

class ConfigServiceTest extends TestCase
{
    public function testReturnsDefaultsWhenNothingConfigured(): void
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturn(null);
        $systemConfig->method('getString')->willReturn('');

        $config = (new ConfigService($systemConfig, new PayloadValidator()))->getConfig('sales-channel-id');

        static::assertTrue($config->active);
        static::assertSame('', $config->containerId);
        static::assertFalse($config->debug);
        static::assertTrue($config->consentMode);
        static::assertSame('shopware', $config->consentSource);
        static::assertSame('head', $config->tagPosition);
        static::assertSame('off', $config->enhancedConversions);
        static::assertSame(180, $config->consentCookieLifetime);
        static::assertSame('', $config->measurementId);
        static::assertSame('', $config->apiSecret);
        static::assertFalse($config->serverSidePurchase);
        static::assertFalse($config->trackRefunds);
        static::assertSame(500, $config->consentWaitForUpdate);
        static::assertTrue($config->remarketing);
    }

    public function testReadsConfiguredValues(): void
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturnCallback(static function (string $key) {
            return match ($key) {
                'Shop4GoogleTagManager.config.active' => true,
                'Shop4GoogleTagManager.config.debug' => true,
                'Shop4GoogleTagManager.config.remarketing' => true,
                default => null,
            };
        });
        $systemConfig->method('getString')->willReturnCallback(static function (string $key, ?string $sc) {
            static::assertSame('sc', $sc);

            return match ($key) {
                'Shop4GoogleTagManager.config.containerId' => '  GTM-ABC123  ',
                'Shop4GoogleTagManager.config.serverContainerUrl' => '  https://gtm.example.com/  ',
                default => '',
            };
        });

        $config = (new ConfigService($systemConfig, new PayloadValidator()))->getConfig('sc');

        static::assertTrue($config->active);
        static::assertTrue($config->debug);
        static::assertTrue($config->remarketing);
        static::assertSame('GTM-ABC123', $config->containerId);
        static::assertSame('https://gtm.example.com', $config->serverContainerUrl);
        static::assertSame('https://gtm.example.com', $config->gtmOrigin());
    }

    public function testInvalidServerContainerUrlIsDiscarded(): void
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturn(null);
        $systemConfig->method('getString')->willReturnCallback(static fn (string $key): string => match ($key) {
            'Shop4GoogleTagManager.config.serverContainerUrl' => 'http://gtm.example.com?a=1',
            default => '',
        });

        $config = (new ConfigService($systemConfig, new PayloadValidator()))->getConfig('sc');

        static::assertSame('', $config->serverContainerUrl);
        static::assertSame('https://www.googletagmanager.com', $config->gtmOrigin());
        static::assertFalse($config->usesServerContainer());
    }

    #[DataProvider('containerIdProvider')]
    public function testContainerIdIsNormalizedDefensively(string $stored, string $expected): void
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturn(null);
        $systemConfig->method('getString')->willReturn($stored);

        $config = (new ConfigService($systemConfig, new PayloadValidator()))->getConfig('sc');

        static::assertSame($expected, $config->containerId);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function containerIdProvider(): array
    {
        return [
            'gueltig' => ['GTM-ABC123', 'GTM-ABC123'],
            'getrimmt' => ['  GTM-OK1  ', 'GTM-OK1'],
            'kleinbuchstaben verworfen' => ['GTM-abc123', ''],
            'falscher prefix verworfen' => ['GA-123456', ''],
            'ohne prefix verworfen' => ['ABC123', ''],
            'script-injection verworfen' => ['GTM-X"><script>alert(1)</script>', ''],
            'zu lang verworfen' => ['GTM-' . str_repeat('A', 21), ''],
            'leer' => ['', ''],
        ];
    }

    #[DataProvider('waitForUpdateProvider')]
    public function testWaitForUpdateIsReadAndClamped(mixed $stored, int $expected): void
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturnCallback(
            static fn (string $key) => $key === 'Shop4GoogleTagManager.config.consentWaitForUpdate' ? $stored : null,
        );
        $systemConfig->method('getString')->willReturn('');

        $config = (new ConfigService($systemConfig, new PayloadValidator()))->getConfig('sc');

        static::assertSame($expected, $config->consentWaitForUpdate);
    }

    /**
     * @return array<string, array{0: mixed, 1: int}>
     */
    public static function waitForUpdateProvider(): array
    {
        return [
            'default bei null' => [null, 500],
            'null-wert erlaubt' => [0, 0],
            'normaler wert' => [200, 200],
            'numerischer string' => ['750', 750],
            'ueber max geklemmt' => [99999, 10000],
            'negativ -> 0' => [-50, 0],
            'nicht numerisch -> default' => ['abc', 500],
        ];
    }

    #[DataProvider('cookieLifetimeProvider')]
    public function testCookieLifetimeIsReadAndClamped(mixed $stored, int $expected): void
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturnCallback(
            static fn (string $key) => $key === 'Shop4GoogleTagManager.config.consentCookieLifetime' ? $stored : null,
        );
        $systemConfig->method('getString')->willReturn('');

        $config = (new ConfigService($systemConfig, new PayloadValidator()))->getConfig('sc');

        static::assertSame($expected, $config->consentCookieLifetime);
    }

    /**
     * @return array<string, array{0: mixed, 1: int}>
     */
    public static function cookieLifetimeProvider(): array
    {
        return [
            'default for null' => [null, 180],
            'valid value' => [30, 30],
            'zero raised to minimum' => [0, 1],
            'above maximum clamped' => [9999, 395],
            'numeric string' => ['365', 365],
            'not numeric falls back to default' => ['abc', 180],
        ];
    }

    #[DataProvider('measurementProtocolFieldProvider')]
    public function testMeasurementProtocolFieldsAreValidatedByPattern(string $key, string $stored, string $expected): void
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturn(null);
        $systemConfig->method('getString')->willReturnCallback(
            static fn (string $requested): string => $requested === 'Shop4GoogleTagManager.config.' . $key ? $stored : '',
        );

        $config = (new ConfigService($systemConfig, new PayloadValidator()))->getConfig('sc');

        static::assertSame($expected, $config->$key);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function measurementProtocolFieldProvider(): array
    {
        return [
            'measurement id valid' => ['measurementId', ' G-ABCD1234 ', 'G-ABCD1234'],
            'measurement id wrong prefix' => ['measurementId', 'UA-123456', ''],
            'measurement id lowercase' => ['measurementId', 'g-abcd1234', ''],
            'api secret valid' => ['apiSecret', 'abc_DEF-1234', 'abc_DEF-1234'],
            'api secret too short' => ['apiSecret', 'short', ''],
            'api secret with illegal character' => ['apiSecret', "abcdefgh\"<script>", ''],
        ];
    }

    public function testServerSideSwitchesAreReadAsBooleans(): void
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturnCallback(static fn (string $key) => match ($key) {
            'Shop4GoogleTagManager.config.serverSidePurchase', 'Shop4GoogleTagManager.config.trackRefunds' => true,
            default => null,
        });
        $systemConfig->method('getString')->willReturn('');

        $config = (new ConfigService($systemConfig, new PayloadValidator()))->getConfig('sc');

        static::assertTrue($config->serverSidePurchase);
        static::assertTrue($config->trackRefunds);
    }

    public function testStandardEventOverrideAcceptsValidValues(): void
    {
        $service = $this->configServiceWithOverride([
            'ga4Event' => 'view_promotion',
            'payload' => ['affiliation' => 'Onlineshop', 'nested' => ['a' => 1]],
        ]);

        $override = $service->getStandardEventOverride('view_item', 'sc');

        static::assertSame('view_promotion', $override['ga4Event']);
        static::assertSame(['affiliation' => 'Onlineshop', 'nested' => ['a' => 1]], $override['payload']);
    }

    public function testStandardEventOverrideRejectsInvalidGa4Name(): void
    {
        $service = $this->configServiceWithOverride([
            'ga4Event' => 'view promotion!',
            'payload' => [],
        ]);

        static::assertSame('', $service->getStandardEventOverride('view_item', 'sc')['ga4Event']);
    }

    public function testStandardEventOverrideSanitizesPayload(): void
    {
        $service = $this->configServiceWithOverride([
            'ga4Event' => '',
            'payload' => [
                'valid' => 'ok',
                'event' => 'darf-nicht',
                'ecommerce' => ['x' => 1],
                'bad key!' => 'x',
                'tooDeep' => ['a' => ['b' => ['c' => 1]]],
            ],
        ]);

        $payload = $service->getStandardEventOverride('purchase', 'sc')['payload'];

        static::assertSame(['valid' => 'ok'], $payload);
    }

    /**
     * @param array<string, mixed> $override
     */
    private function configServiceWithOverride(array $override): ConfigService
    {
        $systemConfig = $this->createMock(SystemConfigService::class);
        $systemConfig->method('get')->willReturnCallback(
            static fn (string $key) => str_contains($key, 'stdOverride.') ? $override : null,
        );
        $systemConfig->method('getString')->willReturn('');

        return new ConfigService($systemConfig, new PayloadValidator());
    }
}
