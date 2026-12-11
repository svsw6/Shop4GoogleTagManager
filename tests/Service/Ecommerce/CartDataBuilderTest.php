<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\Ecommerce;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\Ecommerce\CartDataBuilder;
use Shop4GoogleTagManager\Service\Ecommerce\CartLineItemCollector;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shop4GoogleTagManager\Tests\Support\BuildsLineItemMapper;
use Shop4GoogleTagManager\Tests\Support\LineItemFixtures;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItem\LineItemCollection;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Payment\PaymentMethodEntity;
use Shopware\Core\Checkout\Shipping\ShippingMethodEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class CartDataBuilderTest extends TestCase
{
    use BuildsContexts;
    use BuildsLineItemMapper;

    public function testViewCartCarriesPositionPriceCurrencyAndItems(): void
    {
        $event = $this->builder()->buildViewCart($this->cart(90.0), $this->salesChannelContext());
        $serialized = $event->jsonSerialize();

        static::assertSame('view_cart', $serialized['event']);
        static::assertSame('EUR', $serialized['ecommerce']['currency']);
        static::assertSame(90.0, $serialized['ecommerce']['value']);
        static::assertCount(1, $serialized['ecommerce']['items']);
        static::assertArrayNotHasKey('_once', $serialized);
    }

    public function testNumericFieldsAreNumbersNotStrings(): void
    {
        $eco = $this->builder()->buildViewCart($this->cart(100.0), $this->salesChannelContext())->jsonSerialize()['ecommerce'];

        static::assertIsFloat($eco['value']);
        static::assertIsFloat($eco['items'][0]['price']);
        static::assertIsInt($eco['items'][0]['quantity']);
    }

    public function testNegativePositionPriceIsClampedToZero(): void
    {
        $eco = $this->builder()->buildViewCart($this->cart(-5.0), $this->salesChannelContext())->jsonSerialize()['ecommerce'];

        static::assertSame(0.0, $eco['value']);
    }

    public function testPromotionLineItemsStayOutOfTheItems(): void
    {
        $promotion = LineItemFixtures::cartItem('promo', LineItem::PROMOTION_LINE_ITEM_TYPE, -10.0, good: false);
        $cart = $this->cart(90.0, [LineItemFixtures::cartItem('p1'), $promotion]);

        $eco = $this->builder()->buildViewCart($cart, $this->salesChannelContext())->jsonSerialize()['ecommerce'];

        static::assertCount(1, $eco['items']);
    }

    public function testCheckoutStepsCarryAOnceKeyThatSurvivesTheLogin(): void
    {
        $builder = $this->builder();
        $cart = $this->cart(100.0);
        $context = $this->checkoutContext();

        static::assertSame('begin_checkout', $builder->buildBeginCheckout($cart, $context)->jsonSerialize()['_once']);
        static::assertSame('add_shipping_info', $builder->buildAddShippingInfo($cart, $context)->jsonSerialize()['_once']);
        static::assertSame('add_payment_info', $builder->buildAddPaymentInfo($cart, $context)->jsonSerialize()['_once']);
    }

    public function testAddToCartReportsTheAddedQuantityNotTheCartQuantity(): void
    {
        $inCart = [LineItemFixtures::cartItem('a', unitPrice: 10.0, quantity: 5)];

        $ecommerce = $this->builder()->buildAddToCart($inCart, $this->salesChannelContext(), ['a' => 2])->jsonSerialize()['ecommerce'];

        static::assertSame(2, $ecommerce['items'][0]['quantity']);
        static::assertSame(20.0, $ecommerce['value']);
    }

    public function testShippingAndPaymentStepsNameTheSelectedMethod(): void
    {
        $builder = $this->builder();
        $cart = $this->cart(100.0);
        $context = $this->checkoutContext();

        $shipping = $builder->buildAddShippingInfo($cart, $context)->jsonSerialize()['ecommerce'];
        $payment = $builder->buildAddPaymentInfo($cart, $context)->jsonSerialize()['ecommerce'];

        static::assertSame('Express', $shipping['shipping_tier']);
        static::assertSame('Rechnung', $payment['payment_type']);
        static::assertSame(100.0, $shipping['value']);
        static::assertCount(1, $payment['items']);
    }

    public function testAddToCartSumsTheLineTotalsOfTheAddedItems(): void
    {
        $added = [
            LineItemFixtures::cartItem('a', unitPrice: 10.0, quantity: 2),
            LineItemFixtures::cartItem('b', unitPrice: 5.5),
        ];

        $serialized = $this->builder()->buildAddToCart($added, $this->salesChannelContext())->jsonSerialize();

        static::assertSame('add_to_cart', $serialized['event']);
        static::assertSame(25.5, $serialized['ecommerce']['value']);
        static::assertCount(2, $serialized['ecommerce']['items']);
        static::assertSame(2, $serialized['ecommerce']['items'][0]['quantity']);
        static::assertArrayNotHasKey('_once', $serialized);
    }

    private function builder(): CartDataBuilder
    {
        return new CartDataBuilder(new CartLineItemCollector(), $this->lineItemMapper());
    }

    /**
     * @param list<LineItem>|null $lineItems
     */
    private function cart(float $positionPrice, ?array $lineItems = null): Cart
    {
        $cart = new Cart('token-1');
        $cart->setLineItems(new LineItemCollection($lineItems ?? [LineItemFixtures::cartItem('p1', unitPrice: 50.0, quantity: 2)]));
        $cart->setPrice(new CartPrice(
            $positionPrice,
            $positionPrice,
            $positionPrice,
            new CalculatedTaxCollection(),
            new TaxRuleCollection(),
            CartPrice::TAX_STATE_GROSS,
        ));

        return $cart;
    }

    private function checkoutContext(): SalesChannelContext
    {
        $shipping = new ShippingMethodEntity();
        $shipping->setName('Express');
        $payment = new PaymentMethodEntity();
        $payment->setName('Rechnung');

        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getCurrency')->willReturn($this->salesChannelContext()->getCurrency());
        $context->method('getContext')->willReturn($this->salesChannelContext()->getContext());
        $context->method('getShippingMethod')->willReturn($shipping);
        $context->method('getPaymentMethod')->willReturn($payment);

        return $context;
    }
}
