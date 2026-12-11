<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\MeasurementProtocol;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RequestOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Shop4GoogleTagManager\Service\MeasurementProtocol\ClientIdentity;
use Shop4GoogleTagManager\Service\MeasurementProtocol\MeasurementProtocolClient;
use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shop4GoogleTagManager\Tests\Support\PluginConfigFactory;

class MeasurementProtocolClientTest extends TestCase
{
    public function testPayloadMergesEcommerceIntoFlatParamsAndAddsSession(): void
    {
        $event = new DataLayerEvent('purchase', [
            'affiliation' => 'Shop',
            'ecommerce' => ['transaction_id' => '10001', 'value' => 90.0],
        ]);

        $payload = $this->client(new Response(204))->payload(new ClientIdentity('1.2', '3', true), $event);

        static::assertSame('1.2', $payload['client_id']);
        static::assertSame(['ad_user_data' => 'GRANTED', 'ad_personalization' => 'GRANTED'], $payload['consent']);
        static::assertSame('purchase', $payload['events'][0]['name']);
        static::assertSame(
            ['affiliation' => 'Shop', 'transaction_id' => '10001', 'value' => 90.0, 'engagement_time_msec' => 1, 'session_id' => '3'],
            $payload['events'][0]['params'],
        );
    }

    public function testPayloadDeniesAdConsentAndOmitsSessionWithoutThem(): void
    {
        $payload = $this->client(new Response(204))->payload(new ClientIdentity('1.2'), new DataLayerEvent('refund'));

        static::assertSame(['ad_user_data' => 'DENIED', 'ad_personalization' => 'DENIED'], $payload['consent']);
        static::assertArrayNotHasKey('session_id', $payload['events'][0]['params']);
    }

    public function testPayloadNeverContainsTheOnceKey(): void
    {
        $payload = $this->client(new Response(204))->payload(new ClientIdentity('1.2'), new DataLayerEvent('purchase', [], 'once'));

        static::assertArrayNotHasKey('_once', $payload['events'][0]['params']);
    }

    public function testSendPostsToTheCollectEndpointWithCredentialsInTheQuery(): void
    {
        $http = $this->createMock(ClientInterface::class);
        $http->expects(static::once())->method('request')->with(
            'POST',
            'https://www.google-analytics.com/mp/collect',
            static::callback(static function (array $options): bool {
                return $options[RequestOptions::QUERY] === ['measurement_id' => 'G-ABCD1234', 'api_secret' => 'secret-value']
                    && $options[RequestOptions::JSON]['client_id'] === '1.2'
                    && $options[RequestOptions::HTTP_ERRORS] === false;
            }),
        )->willReturn(new Response(204));

        static::assertTrue($this->send(new MeasurementProtocolClient($http, new NullLogger())));
    }

    public function testNon2xxResponseCountsAsFailure(): void
    {
        static::assertFalse($this->send($this->client(new Response(500))));
    }

    public function testTransportErrorIsLoggedAndReportedAsFailure(): void
    {
        $http = $this->createMock(ClientInterface::class);
        $http->method('request')->willThrowException(new ConnectException('timeout', new Request('POST', 'x')));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('error');

        static::assertFalse($this->send(new MeasurementProtocolClient($http, $logger)));
    }

    private function send(MeasurementProtocolClient $client): bool
    {
        return $client->send(
            PluginConfigFactory::create(['measurementId' => 'G-ABCD1234', 'apiSecret' => 'secret-value']),
            new ClientIdentity('1.2'),
            new DataLayerEvent('purchase'),
        );
    }

    private function client(Response $response): MeasurementProtocolClient
    {
        $http = $this->createMock(ClientInterface::class);
        $http->method('request')->willReturn($response);

        return new MeasurementProtocolClient($http, new NullLogger());
    }
}
