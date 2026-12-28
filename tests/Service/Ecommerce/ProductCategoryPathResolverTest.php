<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\Ecommerce;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\Ecommerce\ProductCategoryPathResolver;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Category\Service\CategoryBreadcrumbBuilder;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryCollection;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;

class ProductCategoryPathResolverTest extends TestCase
{
    use BuildsContexts;

    public function testDeepestVisibleCategoryIsLoadedInOneSearchForAllProducts(): void
    {
        $builder = $this->createMock(CategoryBreadcrumbBuilder::class);
        $builder->expects(static::never())->method('getProductSeoCategory');

        $resolver = new ProductCategoryPathResolver(
            $this->repository(new ProductCollection([
                $this->product('p1', ['top', 'deep']),
                $this->product('p2', ['top']),
                $this->product('p3', ['hidden']),
            ])),
            $this->repository(new CategoryCollection([$this->category('top', 2), $this->category('deep', 3)])),
            $builder,
        );

        static::assertSame(
            ['p1' => ['deep'], 'p2' => ['top'], 'p3' => []],
            $resolver->resolve(['p1', 'p2', 'p3', null], $this->salesChannelContext()),
        );
    }

    public function testMainCategoryOfTheSalesChannelWins(): void
    {
        $product = $this->product('p1', ['top', 'deep']);
        $product->setMainCategories(new MainCategoryCollection([
            $this->mainCategory('m1', 'other-channel', 'deep'),
            $this->mainCategory('m2', 'sc-1', 'top'),
        ]));

        $resolver = new ProductCategoryPathResolver(
            $this->repository(new ProductCollection([$product])),
            $this->repository(new CategoryCollection([$this->category('top', 2), $this->category('deep', 3)])),
            $this->createMock(CategoryBreadcrumbBuilder::class),
        );

        static::assertSame(['p1' => ['top']], $resolver->resolve(['p1'], $this->salesChannelContext()));
    }

    public function testProductsWithoutAssignedCategoryUseTheCoreLookup(): void
    {
        $builder = $this->createMock(CategoryBreadcrumbBuilder::class);
        $builder->expects(static::once())->method('getProductSeoCategory')->willReturn($this->category('stream', 2));

        $categories = $this->createMock(EntityRepository::class);
        $categories->expects(static::never())->method('search');

        $resolver = new ProductCategoryPathResolver(
            $this->repository(new ProductCollection([$this->product('p1', [])])),
            $categories,
            $builder,
        );

        static::assertSame(['p1' => ['stream']], $resolver->resolve(['p1'], $this->salesChannelContext()));
    }

    private function repository(EntityCollection $entities): EntityRepository
    {
        $result = $this->createMock(EntitySearchResult::class);
        $result->method('getEntities')->willReturn($entities);

        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(static::once())->method('search')->willReturn($result);

        return $repository;
    }

    private function product(string $id, array $categoryIds): ProductEntity
    {
        $product = new ProductEntity();
        $product->setId($id);
        $product->setUniqueIdentifier($id);
        $product->setCategoryIds($categoryIds);

        return $product;
    }

    private function category(string $id, int $level): CategoryEntity
    {
        $category = new CategoryEntity();
        $category->setId($id);
        $category->setUniqueIdentifier($id);
        $category->setLevel($level);
        $category->setName($id);
        $category->setTranslated(['name' => $id, 'breadcrumb' => [$id => $id]]);
        $category->setBreadcrumb([$id => $id]);

        return $category;
    }

    private function mainCategory(string $id, string $salesChannelId, string $categoryId): MainCategoryEntity
    {
        $mainCategory = new MainCategoryEntity();
        $mainCategory->setId($id);
        $mainCategory->setUniqueIdentifier($id);
        $mainCategory->setSalesChannelId($salesChannelId);
        $mainCategory->setCategoryId($categoryId);

        return $mainCategory;
    }
}
