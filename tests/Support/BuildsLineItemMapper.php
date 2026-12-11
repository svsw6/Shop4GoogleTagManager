<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Support;

use Shop4GoogleTagManager\Service\Ecommerce\ItemFactory;
use Shop4GoogleTagManager\Service\Ecommerce\LineItemMapper;
use Shop4GoogleTagManager\Service\Ecommerce\ManufacturerNameResolver;
use Shop4GoogleTagManager\Service\Ecommerce\ProductCategoryPathResolver;

trait BuildsLineItemMapper
{
    /**
     * @param array<string, string> $brands
     * @param array<string, list<string>> $categoryPaths
     */
    protected function lineItemMapper(array $brands = [], array $categoryPaths = []): LineItemMapper
    {
        $manufacturers = $this->createMock(ManufacturerNameResolver::class);
        $manufacturers->method('resolve')->willReturn($brands);

        $categories = $this->createMock(ProductCategoryPathResolver::class);
        $categories->method('resolve')->willReturn($categoryPaths);

        return new LineItemMapper(new ItemFactory(), $manufacturers, $categories);
    }
}
