<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Controller;

use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Service\DataLayerService;
use Shop4GoogleTagManager\Service\PendingEventStore;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['storefront']])]
class UserDataController
{
    public function __construct(
        private readonly ConfigService $configService,
        private readonly ConsentService $consentService,
        private readonly DataLayerService $dataLayerService,
        private readonly PendingEventStore $pendingEventStore,
    ) {
    }

    #[Route(
        path: '/s4gtm/user-data',
        name: 's4gtm.user-data',
        methods: ['GET'],
        defaults: ['_httpCache' => false, 'XmlHttpRequest' => true],
    )]
    public function userData(Request $request, SalesChannelContext $context): JsonResponse
    {
        $salesChannelId = $context->getSalesChannelId();
        $operational = $this->configService->getConfig($salesChannelId)->isOperational();

        $user = $operational && $this->consentService->isAnalyticsGranted($request, $salesChannelId)
            ? $this->dataLayerService->buildUserData($context)
            : [];

        $enhancedConversion = $operational && $this->consentService->isMarketingGranted($request, $salesChannelId)
            ? $this->dataLayerService->buildEnhancedConversionData($context)
            : [];

        $payload = ['user' => $user === [] ? new \stdClass() : $user];
        if ($enhancedConversion !== []) {
            $payload['enhancedConversion'] = $enhancedConversion;
        }

        return NoStoreJsonResponse::create($payload);
    }

    #[Route(
        path: '/s4gtm/pending-events',
        name: 's4gtm.pending-events',
        methods: ['POST'],
        defaults: ['_httpCache' => false, 'XmlHttpRequest' => true],
    )]
    public function pendingEvents(Request $request, SalesChannelContext $context): JsonResponse
    {
        $tracksEvents = $this->configService->getConfig($context->getSalesChannelId())->tracksEvents();

        return NoStoreJsonResponse::create([
            'events' => $request->isXmlHttpRequest() && $tracksEvents ? $this->pendingEventStore->pull() : [],
        ]);
    }
}
