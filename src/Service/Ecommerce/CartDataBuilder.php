<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItem\LineItemCollection;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class CartDataBuilder
{
    use RoundsMonetaryValues;

    public function __construct(
        private readonly CartLineItemCollector $lineItemCollector,
        private readonly LineItemMapper $lineItemMapper,
    ) {
    }

    public function preloadItems(Cart $cart, SalesChannelContext $context): void
    {
        $this->lineItemMapper->mapCartItems($this->lineItemCollector->collect($cart->getLineItems()), $context);
    }

    public function buildViewCart(Cart $cart, SalesChannelContext $context): DataLayerEvent
    {
        return new DataLayerEvent('view_cart', ['ecommerce' => $this->cartEcommerce($cart, $context)]);
    }

    public function buildBeginCheckout(Cart $cart, SalesChannelContext $context): DataLayerEvent
    {
        return $this->checkoutStep('begin_checkout', $cart, $context);
    }

    public function buildAddShippingInfo(Cart $cart, SalesChannelContext $context): DataLayerEvent
    {
        $method = $context->getShippingMethod();

        return $this->checkoutStep('add_shipping_info', $cart, $context, [
            'shipping_tier' => $method->getTranslation('name') ?? $method->getName(),
        ]);
    }

    public function buildAddPaymentInfo(Cart $cart, SalesChannelContext $context): DataLayerEvent
    {
        $method = $context->getPaymentMethod();

        return $this->checkoutStep('add_payment_info', $cart, $context, [
            'payment_type' => $method->getTranslation('name') ?? $method->getName(),
        ]);
    }

    /**
     * @param list<LineItem> $addedLineItems
     * @param array<string, int> $addedQuantities
     */
    public function buildAddToCart(array $addedLineItems, SalesChannelContext $context, array $addedQuantities = []): DataLayerEvent
    {
        $lineItems = $this->lineItemCollector->collect(new LineItemCollection($addedLineItems));
        $items = $this->lineItemMapper->mapCartItems($lineItems, $context);

        foreach ($lineItems as $index => $lineItem) {
            $items[$index]['quantity'] = $addedQuantities[$lineItem->getId()] ?? $items[$index]['quantity'];
        }

        return new DataLayerEvent('add_to_cart', [
            'ecommerce' => [
                'currency' => $context->getCurrency()->getIsoCode(),
                'value' => $this->round(array_sum(array_map(
                    static fn (array $item): float => $item['price'] * $item['quantity'],
                    $items,
                ))),
                'items' => $items,
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $stepData
     */
    private function checkoutStep(string $event, Cart $cart, SalesChannelContext $context, array $stepData = []): DataLayerEvent
    {
        $ecommerce = $this->cartEcommerce($cart, $context);
        $items = $ecommerce['items'];
        unset($ecommerce['items']);

        return new DataLayerEvent(
            $event,
            ['ecommerce' => [...$ecommerce, ...$stepData, 'items' => $items]],
            $event,
        );
    }

    /**
     * @return array{currency: string, value: float, items: list<array<string, mixed>>}
     */
    private function cartEcommerce(Cart $cart, SalesChannelContext $context): array
    {
        return [
            'currency' => $context->getCurrency()->getIsoCode(),
            'value' => $this->round(max(0.0, $cart->getPrice()->getPositionPrice())),
            'items' => $this->lineItemMapper->mapCartItems(
                $this->lineItemCollector->collect($cart->getLineItems()),
                $context,
            ),
        ];
    }
}
