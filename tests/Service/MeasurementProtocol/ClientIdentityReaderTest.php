<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\MeasurementProtocol;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Service\MeasurementProtocol\ClientIdentity;
use Shop4GoogleTagManager\Service\MeasurementProtocol\ClientIdentityReader;
use Shop4GoogleTagManager\Tests\Support\BuildsConfigService;
use Shop4GoogleTagManager\Tests\Support\PluginConfigFactory;
use Symfony\Component\HttpFoundation\Request;

class ClientIdentityReaderTest extends TestCase
{
    use BuildsConfigService;

    public function testClientIdIsReadFromTheGa1Cookie(): void
    {
        $identity = $this->read(['_ga' => 'GA1.1.123456789.1700000000']);

        static::assertNotNull($identity);
        static::assertSame('123456789.1700000000', $identity->clientId);
        static::assertNull($identity->sessionId);
        static::assertFalse($identity->adUserDataGranted);
    }

    #[DataProvider('sessionCookieProvider')]
    public function testSessionIdIsReadFromGs1AndGs2Cookies(string $sessionCookie, ?string $expected): void
    {
        $identity = $this->read(['_ga' => 'GA1.1.123456789.1700000000', '_ga_ABCD1234' => $sessionCookie]);

        static::assertNotNull($identity);
        static::assertSame($expected, $identity->sessionId);
    }

    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    public static function sessionCookieProvider(): array
    {
        return [
            'gs1 format' => ['GS1.1.1700000555.5.1.1700000600.0.0.0', '1700000555'],
            'gs2 format' => ['GS2.1.s1700000777$o1$g1$t1700000800$j0$l0$h0', '1700000777'],
            'unknown format' => ['XX1.1.123', null],
            'empty' => ['', null],
        ];
    }

    public function testSessionCookieOfAnotherMeasurementIdIsIgnored(): void
    {
        $identity = $this->read(['_ga' => 'GA1.1.123456789.1700000000', '_ga_OTHER9999' => 'GS1.1.1700000555.5.1']);

        static::assertNotNull($identity);
        static::assertNull($identity->sessionId);
    }

    public function testNoIdentityWithoutAnalyticsConsent(): void
    {
        static::assertNull($this->read(['_ga' => 'GA1.1.123456789.1700000000'], analyticsConsent: false));
    }

    public function testNoIdentityWithoutAValidClientCookie(): void
    {
        static::assertNull($this->read([]));
        static::assertNull($this->read(['_ga' => 'garbage']));
        static::assertNull($this->read(['_ga' => 'GA1.1.abc.def']));
    }

    public function testAdUserDataFollowsTheMarketingConsent(): void
    {
        $identity = $this->read(['_ga' => 'GA1.1.123456789.1700000000'], marketingConsent: true);

        static::assertNotNull($identity);
        static::assertTrue($identity->adUserDataGranted);
    }

    public function testConsentIsNotRequiredWhenConsentIsNotManaged(): void
    {
        $identity = $this->read(['_ga' => 'GA1.1.123456789.1700000000'], analyticsConsent: false, source: 'none');

        static::assertNotNull($identity);
        static::assertTrue($identity->adUserDataGranted);
    }

    /**
     * @param array<string, string> $cookies
     */
    private function read(array $cookies, bool $analyticsConsent = true, bool $marketingConsent = false, string $source = 'shopware'): ?ClientIdentity
    {
        if ($analyticsConsent) {
            $cookies[ConsentService::COOKIE_ANALYTICS] = '1';
        }
        if ($marketingConsent) {
            $cookies[ConsentService::COOKIE_MARKETING] = '1';
        }

        $config = ['consentSource' => $source, 'measurementId' => 'G-ABCD1234', 'apiSecret' => 'secret-value'];

        return (new ClientIdentityReader(new ConsentService($this->configService($config))))
            ->read(new Request([], [], [], $cookies), PluginConfigFactory::create($config), 'sc');
    }
}
