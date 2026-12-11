<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\Ecommerce;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\Ecommerce\OrderLineItemCollector;
use Shop4GoogleTagManager\Tests\Support\LineItemFixtures;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;

class OrderLineItemCollectorTest extends TestCase
{
    public function testProductsAreCollectedAndPromotionsSkipped(): void
    {
        $product = LineItemFixtures::orderItem('p1');
        $promotion = LineItemFixtures::orderItem('promo', LineItem::PROMOTION_LINE_ITEM_TYPE, -10.0, good: false);

        static::assertSame([$product], $this->collect([$product, $promotion]));
    }

    public function testContainerIsReplacedByItsProductChildren(): void
    {
        $container = LineItemFixtures::orderItem('bundle', LineItem::CONTAINER_LINE_ITEM, 0.0);
        $first = LineItemFixtures::orderItem('c1', parentId: 'bundle');
        $second = LineItemFixtures::orderItem('c2', parentId: 'bundle');

        static::assertSame([$first, $second], $this->collect([$container, $first, $second]));
    }

    public function testNestedContainersAreResolvedRecursively(): void
    {
        $outer = LineItemFixtures::orderItem('outer', LineItem::CONTAINER_LINE_ITEM);
        $inner = LineItemFixtures::orderItem('inner', LineItem::CONTAINER_LINE_ITEM, parentId: 'outer');
        $product = LineItemFixtures::orderItem('deep', parentId: 'inner');

        static::assertSame([$product], $this->collect([$outer, $inner, $product]));
    }

    public function testCustomGoodWithoutChildrenIsKeptAsItem(): void
    {
        $custom = LineItemFixtures::orderItem('custom', LineItem::CUSTOM_LINE_ITEM_TYPE);

        static::assertSame([$custom], $this->collect([$custom]));
    }

    public function testOrderWithoutLineItemsYieldsNothing(): void
    {
        static::assertSame([], (new OrderLineItemCollector())->collect(new OrderEntity()));
    }

    /**
     * @param list<OrderLineItemEntity> $lineItems
     * @return list<OrderLineItemEntity>
     */
    private function collect(array $lineItems): array
    {
        $order = new OrderEntity();
        $order->setLineItems(new OrderLineItemCollection($lineItems));

        return (new OrderLineItemCollector())->collect($order);
    }
}
