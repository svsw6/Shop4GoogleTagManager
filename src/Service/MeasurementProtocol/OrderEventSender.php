<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\MeasurementProtocol;

use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\Ecommerce\OrderDataBuilder;
use Shop4GoogleTagManager\Service\StandardEventDecorator;
use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextRestorer;

class OrderEventSender
{
    public function __construct(
        private readonly ConfigService $configService,
        private readonly OrderTrackingStore $trackingStore,
        private readonly OrderDataBuilder $orderDataBuilder,
        private readonly StandardEventDecorator $standardEventDecorator,
        private readonly MeasurementProtocolClient $client,
        private readonly SalesChannelContextRestorer $contextRestorer,
    ) {
    }

    public function sendMissingPurchase(string $orderId, Context $context): void
    {
        $order = $this->trackingStore->loadOrder($orderId, $context);
        if ($order === null || !$this->configService->getConfig($order->getSalesChannelId())->sendsServerSidePurchase()) {
            return;
        }

        $state = $this->trackingStore->read($order);
        if ($state->identity === null || $state->purchaseTracked) {
            return;
        }

        $salesChannelContext = $this->contextRestorer->restoreByOrder($orderId, $context);
        $event = $this->orderDataBuilder->buildPurchase($order, $salesChannelContext);

        if ($this->send($order, $state->identity, $event)) {
            $this->trackingStore->save($orderId, $state->withPurchaseTracked(), $context);
        }
    }

    public function sendRefund(string $orderId, Context $context): void
    {
        $order = $this->trackingStore->loadOrder($orderId, $context);
        if ($order === null || !$this->configService->getConfig($order->getSalesChannelId())->sendsRefunds()) {
            return;
        }

        $state = $this->trackingStore->read($order);
        if ($state->identity === null || !$state->purchaseTracked || $state->refundSent) {
            return;
        }

        $salesChannelContext = $this->contextRestorer->restoreByOrder($orderId, $context);
        $event = $this->orderDataBuilder->buildRefund($order, $salesChannelContext);

        if ($this->send($order, $state->identity, $event)) {
            $this->trackingStore->save($orderId, $state->withRefundSent(), $context);
        }
    }

    private function send(OrderEntity $order, ClientIdentity $identity, DataLayerEvent $event): bool
    {
        $salesChannelId = $order->getSalesChannelId();

        return $this->client->send(
            $this->configService->getConfig($salesChannelId),
            $identity,
            $this->standardEventDecorator->apply($event, $salesChannelId),
        );
    }
}
