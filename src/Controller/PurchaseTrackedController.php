<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Controller;

use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderTrackingStore;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route(defaults: ['_routeScope' => ['storefront']])]
class PurchaseTrackedController
{
    public function __construct(
        private readonly OrderTrackingStore $trackingStore,
    ) {
    }

    #[Route(
        path: '/s4gtm/purchase-tracked/{orderId}/{deepLinkCode}',
        name: 's4gtm.purchase-tracked',
        methods: ['POST'],
        defaults: ['_httpCache' => false, 'XmlHttpRequest' => true],
    )]
    public function purchaseTracked(string $orderId, string $deepLinkCode, SalesChannelContext $context): JsonResponse
    {
        $order = $this->trackingStore->loadOrder($orderId, $context->getContext());
        if ($order === null || $order->getDeepLinkCode() === null || !hash_equals($order->getDeepLinkCode(), $deepLinkCode)) {
            return NoStoreJsonResponse::create(['tracked' => false]);
        }

        $state = $this->trackingStore->read($order);
        if ($state->identity !== null && !$state->purchaseTracked) {
            $this->trackingStore->save($orderId, $state->withPurchaseTracked(), $context->getContext());
        }

        return NoStoreJsonResponse::create(['tracked' => true]);
    }
}
