<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\MeasurementProtocol;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\RequestOptions;
use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shop4GoogleTagManager\Struct\PluginConfig;

class MeasurementProtocolClient
{
    private const ENDPOINT = 'https://www.google-analytics.com/mp/collect';
    private const TIMEOUT_SECONDS = 5;
    private const ENGAGEMENT_TIME_MSEC = 1;
    private const REDACTED = '***';

    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function send(PluginConfig $config, ClientIdentity $identity, DataLayerEvent $event): bool
    {
        try {
            $response = $this->httpClient->request('POST', self::ENDPOINT, [
                RequestOptions::QUERY => ['measurement_id' => $config->measurementId, 'api_secret' => $config->apiSecret],
                RequestOptions::JSON => $this->payload($identity, $event),
                RequestOptions::TIMEOUT => self::TIMEOUT_SECONDS,
                RequestOptions::HTTP_ERRORS => false,
            ]);
        } catch (\Throwable $exception) {
            $this->logger->error('s4gtm: sending ' . $event->event . ' to Google Analytics failed', [
                'exception' => str_replace($config->apiSecret, self::REDACTED, $exception->getMessage()),
            ]);

            return false;
        }

        return $response->getStatusCode() >= 200 && $response->getStatusCode() < 300;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(ClientIdentity $identity, DataLayerEvent $event): array
    {
        $consent = $identity->adUserDataGranted ? 'GRANTED' : 'DENIED';

        return [
            'client_id' => $identity->clientId,
            'consent' => ['ad_user_data' => $consent, 'ad_personalization' => $consent],
            'events' => [[
                'name' => $event->event,
                'params' => $this->params($identity, $event),
            ]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function params(ClientIdentity $identity, DataLayerEvent $event): array
    {
        $data = $event->data;
        $ecommerce = \is_array($data['ecommerce'] ?? null) ? $data['ecommerce'] : [];
        unset($data['ecommerce']);

        $params = [...$data, ...$ecommerce, 'engagement_time_msec' => self::ENGAGEMENT_TIME_MSEC];
        if ($identity->sessionId !== null) {
            $params['session_id'] = $identity->sessionId;
        }

        return $params;
    }
}
