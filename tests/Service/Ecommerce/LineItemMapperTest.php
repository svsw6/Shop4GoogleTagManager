<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\Ecommerce;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\Ecommerce\ItemFactory;
use Shop4GoogleTagManager\Service\Ecommerce\LineItemMapper;
use Shop4GoogleTagManager\Service\Ecommerce\ManufacturerNameResolver;
use Shop4GoogleTagManager\Service\Ecommerce\ProductCategoryPathResolver;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shop4GoogleTagManager\Tests\Support\BuildsLineItemMapper;
use Shop4GoogleTagManager\Tests\Support\LineItemFixtures;

class LineItemMapperTest extends TestCase
{
    use BuildsContexts;
    use BuildsLineItemMapper;

    public function testCartItemsReceiveBrandAndCategoryPathByLookup(): void
    {
        $lineItem = LineItemFixtures::cartItem('line', payload: ['productNumber' => 'SW-1', 'manufacturerId' => 'man-1']);

        $items = $this->lineItemMapper(['man-1' => 'ACME'], ['line-ref' => ['Food', 'Bread']])
            ->mapCartItems([$lineItem], $this->salesChannelContext());

        static::assertCount(1, $items);
        static::assertSame('SW-1', $items[0]['item_id']);
        static::assertSame('ACME', $items[0]['item_brand']);
        static::assertSame('Food', $items[0]['item_category']);
        static::assertSame('Bread', $items[0]['item_category2']);
    }

    public function testCartItemsWithoutLookupHitFallBackToPayloadBrand(): void
    {
        $lineItem = LineItemFixtures::cartItem('line', payload: ['manufacturerName' => 'Payload Brand']);

        $items = $this->lineItemMapper([], [])->mapCartItems([$lineItem], $this->salesChannelContext());

        static::assertSame('Payload Brand', $items[0]['item_brand']);
        static::assertArrayNotHasKey('item_category', $items[0]);
    }

    public function testOrderItemsAreResolvedByProductId(): void
    {
        $lineItem = LineItemFixtures::orderItem('line', payload: ['productNumber' => 'SW-2', 'manufacturerId' => 'man-2']);
        $lineItem->setProductId('prod-2');

        $items = $this->lineItemMapper(['man-2' => 'Brand'], ['prod-2' => ['Drinks']])
            ->mapOrderItems([$lineItem], $this->salesChannelContext());

        static::assertSame('SW-2', $items[0]['item_id']);
        static::assertSame('Brand', $items[0]['item_brand']);
        static::assertSame('Drinks', $items[0]['item_category']);
    }

    public function testNonProductCartItemsGetNoCategoryLookup(): void
    {
        $custom = LineItemFixtures::cartItem('custom', 'custom');

        $categories = $this->createMock(ProductCategoryPathResolver::class);
        $categories->expects(static::once())->method('resolve')->with([null])->willReturn([]);

        $manufacturers = $this->createMock(ManufacturerNameResolver::class);
        $manufacturers->method('resolve')->willReturn([]);

        $items = (new LineItemMapper(new ItemFactory(), $manufacturers, $categories))
            ->mapCartItems([$custom], $this->salesChannelContext());

        static::assertCount(1, $items);
    }
}
