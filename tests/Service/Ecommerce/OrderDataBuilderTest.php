<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\Ecommerce;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\Ecommerce\OrderDataBuilder;
use Shop4GoogleTagManager\Service\Ecommerce\OrderLineItemCollector;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shop4GoogleTagManager\Tests\Support\BuildsLineItemMapper;
use Shop4GoogleTagManager\Tests\Support\LineItemFixtures;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTax;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\System\Currency\CurrencyEntity;

class OrderDataBuilderTest extends TestCase
{
    use BuildsContexts;
    use BuildsLineItemMapper;

    public function testPurchaseMapsTransactionAndAmounts(): void
    {
        $serialized = $this->builder()->buildPurchase($this->order(), $this->salesChannelContext())->jsonSerialize();
        $eco = $serialized['ecommerce'];

        static::assertSame('purchase', $serialized['event']);
        static::assertSame('10001', $eco['transaction_id']);
        static::assertSame('EUR', $eco['currency']);
        static::assertSame(90.0, $eco['value']);
        static::assertSame(19.0, $eco['tax']);
        static::assertSame(5.0, $eco['shipping']);
        static::assertSame('SUMMER10', $eco['coupon']);
        static::assertCount(1, $eco['items']);
        static::assertSame('p1', $eco['items'][0]['item_id']);
    }

    public function testNumericFieldsAreNumbersNotStrings(): void
    {
        $eco = $this->builder()->buildPurchase($this->order(), $this->salesChannelContext())->jsonSerialize()['ecommerce'];

        static::assertIsFloat($eco['value']);
        static::assertIsFloat($eco['tax']);
        static::assertIsFloat($eco['shipping']);
        static::assertIsFloat($eco['items'][0]['price']);
        static::assertIsInt($eco['items'][0]['quantity']);
    }

    public function testRefundSharesTheTransactionPayloadOfThePurchase(): void
    {
        $builder = $this->builder();
        $order = $this->order();
        $context = $this->salesChannelContext();

        $refund = $builder->buildRefund($order, $context)->jsonSerialize();

        static::assertSame('refund', $refund['event']);
        static::assertSame(
            $builder->buildPurchase($order, $context)->jsonSerialize()['ecommerce'],
            $refund['ecommerce'],
        );
    }

    public function testOrderCurrencyWinsOverTheContextCurrency(): void
    {
        $currency = new CurrencyEntity();
        $currency->setId('chf');
        $currency->setIsoCode('CHF');
        $order = $this->order();
        $order->setCurrency($currency);

        $eco = $this->builder()->buildPurchase($order, $this->salesChannelContext())->jsonSerialize()['ecommerce'];

        static::assertSame('CHF', $eco['currency']);
    }

    public function testOrderWithoutPromotionHasEmptyCoupon(): void
    {
        $order = $this->order();
        $order->setLineItems(new OrderLineItemCollection([LineItemFixtures::orderItem('p1')]));

        $eco = $this->builder()->buildPurchase($order, $this->salesChannelContext())->jsonSerialize()['ecommerce'];

        static::assertSame('', $eco['coupon']);
    }

    private function builder(): OrderDataBuilder
    {
        return new OrderDataBuilder(new OrderLineItemCollector(), $this->lineItemMapper());
    }

    private function order(): OrderEntity
    {
        $product = LineItemFixtures::orderItem('p1', unitPrice: 50.0, quantity: 2);
        $promotion = LineItemFixtures::orderItem(
            'promo',
            LineItem::PROMOTION_LINE_ITEM_TYPE,
            -10.0,
            good: false,
            payload: ['code' => 'SUMMER10'],
        );

        $order = new OrderEntity();
        $order->setId('order-1');
        $order->setOrderNumber('10001');
        $order->setPositionPrice(90.0);
        $order->setShippingTotal(5.0);
        $order->setPrice(new CartPrice(
            100.0,
            119.0,
            90.0,
            new CalculatedTaxCollection([new CalculatedTax(19.0, 19.0, 100.0)]),
            new TaxRuleCollection(),
            CartPrice::TAX_STATE_GROSS,
        ));
        $order->setLineItems(new OrderLineItemCollection([$product, $promotion]));

        return $order;
    }
}
