<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\MeasurementProtocol;

use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Struct\PluginConfig;
use Symfony\Component\HttpFoundation\Request;

class ClientIdentityReader
{
    private const CLIENT_COOKIE = '_ga';
    private const CLIENT_ID_PATTERN = '/^GA\d\.\d+\.(\d+\.\d+)$/';
    private const SESSION_ID_PATTERNS = ['/^GS1\.\d+\.(\d+)\./', '/^GS2\.\d+\.s(\d+)/'];

    public function __construct(
        private readonly ConsentService $consentService,
    ) {
    }

    public function read(Request $request, PluginConfig $config, string $salesChannelId): ?ClientIdentity
    {
        if (!$this->consentService->isAnalyticsGranted($request, $salesChannelId)) {
            return null;
        }

        $clientId = $this->match([self::CLIENT_ID_PATTERN], (string) $request->cookies->get(self::CLIENT_COOKIE, ''));
        if ($clientId === null) {
            return null;
        }

        $sessionCookie = self::CLIENT_COOKIE . '_' . substr($config->measurementId, 2);

        return new ClientIdentity(
            $clientId,
            $this->match(self::SESSION_ID_PATTERNS, (string) $request->cookies->get($sessionCookie, '')),
            $this->consentService->isMarketingGranted($request, $salesChannelId),
        );
    }

    /**
     * @param list<string> $patterns
     */
    private function match(array $patterns, string $value): ?string
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $value, $matches) === 1) {
                return $matches[1];
            }
        }

        return null;
    }
}
