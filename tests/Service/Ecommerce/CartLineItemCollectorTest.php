<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\Ecommerce;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\Ecommerce\CartLineItemCollector;
use Shop4GoogleTagManager\Tests\Support\LineItemFixtures;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItem\LineItemCollection;

class CartLineItemCollectorTest extends TestCase
{
    public function testProductsAreCollectedAndPromotionsSkipped(): void
    {
        $product = LineItemFixtures::cartItem('p1');
        $promotion = LineItemFixtures::cartItem('promo', LineItem::PROMOTION_LINE_ITEM_TYPE, -10.0, good: false);

        $collected = (new CartLineItemCollector())->collect(new LineItemCollection([$product, $promotion]));

        static::assertSame([$product], $collected);
    }

    public function testContainerIsReplacedByItsProductChildren(): void
    {
        $first = LineItemFixtures::cartItem('c1');
        $second = LineItemFixtures::cartItem('c2');
        $container = LineItemFixtures::cartItem('bundle', LineItem::CONTAINER_LINE_ITEM, 0.0);
        $container->addChild($first);
        $container->addChild($second);

        $collected = (new CartLineItemCollector())->collect(new LineItemCollection([$container]));

        static::assertSame([$first, $second], $collected);
    }

    public function testNestedContainersAreResolvedRecursively(): void
    {
        $product = LineItemFixtures::cartItem('deep');
        $inner = LineItemFixtures::cartItem('inner', LineItem::CONTAINER_LINE_ITEM);
        $inner->addChild($product);
        $outer = LineItemFixtures::cartItem('outer', LineItem::CONTAINER_LINE_ITEM);
        $outer->addChild($inner);

        static::assertSame([$product], (new CartLineItemCollector())->collect(new LineItemCollection([$outer])));
    }

    public function testCustomGoodWithoutChildrenIsKeptAsItem(): void
    {
        $custom = LineItemFixtures::cartItem('custom', LineItem::CUSTOM_LINE_ITEM_TYPE);

        static::assertSame([$custom], (new CartLineItemCollector())->collect(new LineItemCollection([$custom])));
    }

    public function testEmptyCartYieldsNothing(): void
    {
        static::assertSame([], (new CartLineItemCollector())->collect(new LineItemCollection()));
    }
}
