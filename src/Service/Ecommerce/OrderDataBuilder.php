<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class OrderDataBuilder
{
    use RoundsMonetaryValues;

    public function __construct(
        private readonly OrderLineItemCollector $lineItemCollector,
        private readonly LineItemMapper $lineItemMapper,
    ) {
    }

    public function buildPurchase(OrderEntity $order, SalesChannelContext $context): DataLayerEvent
    {
        return new DataLayerEvent('purchase', ['ecommerce' => $this->transaction($order, $context)]);
    }

    public function buildRefund(OrderEntity $order, SalesChannelContext $context): DataLayerEvent
    {
        return new DataLayerEvent('refund', ['ecommerce' => $this->transaction($order, $context)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function transaction(OrderEntity $order, SalesChannelContext $context): array
    {
        return [
            'transaction_id' => $order->getOrderNumber(),
            'currency' => $order->getCurrency()?->getIsoCode() ?? $context->getCurrency()->getIsoCode(),
            'value' => $this->round(max(0.0, $order->getPositionPrice())),
            'tax' => $this->round($order->getPrice()->getCalculatedTaxes()->getAmount()),
            'shipping' => $this->round($order->getShippingTotal()),
            'coupon' => $this->resolveCoupon($order),
            'items' => $this->lineItemMapper->mapOrderItems($this->lineItemCollector->collect($order), $context),
        ];
    }

    private function resolveCoupon(OrderEntity $order): string
    {
        foreach ($order->getLineItems() ?? [] as $lineItem) {
            $code = ($lineItem->getPayload() ?? [])['code'] ?? '';
            if ($lineItem->getType() === LineItem::PROMOTION_LINE_ITEM_TYPE && $code !== '') {
                return (string) $code;
            }
        }

        return '';
    }
}
