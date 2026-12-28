<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Category\Service\CategoryBreadcrumbBuilder;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\ContainsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\OrFilter;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Contracts\Service\ResetInterface;

class ProductCategoryPathResolver implements ResetInterface
{
    /** @var array<string, array<string, list<string>>> */
    private array $cache = [];

    /**
     * @param EntityRepository<ProductCollection> $productRepository
     */
    public function __construct(
        private readonly EntityRepository $productRepository,
        private readonly EntityRepository $categoryRepository,
        private readonly CategoryBreadcrumbBuilder $breadcrumbBuilder,
    ) {
    }

    /**
     * @param list<string|null> $productIds
     *
     * @return array<string, list<string>>
     */
    public function resolve(array $productIds, SalesChannelContext $context): array
    {
        $ids = array_values(array_unique(array_filter($productIds)));
        if ($ids === []) {
            return [];
        }

        $cacheKey = $context->getSalesChannelId() . '|' . $context->getLanguageId();
        $known = $this->cache[$cacheKey] ?? [];

        $missing = array_values(array_diff($ids, array_keys($known)));
        if ($missing !== []) {
            $known += $this->load($missing, $context);
            $this->cache[$cacheKey] = $known;
        }

        return array_intersect_key($known, array_flip($ids));
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    /**
     * @param list<string> $productIds
     *
     * @return array<string, list<string>>
     */
    private function load(array $productIds, SalesChannelContext $context): array
    {
        $paths = array_fill_keys($productIds, []);
        $rootCategoryId = $context->getSalesChannel()->getNavigationCategoryId();

        $criteria = new Criteria($productIds);
        $criteria->addAssociation('mainCategories');

        $products = $this->productRepository->search($criteria, $context->getContext())->getEntities();
        $categories = $this->loadVisibleCategories($products, $context);
        foreach ($products as $product) {
            $paths[$product->getId()] = CategoryPath::fromCategory(
                $this->seoCategory($product, $categories, $context),
                $rootCategoryId,
            );
        }

        return $paths;
    }

    private function loadVisibleCategories(ProductCollection $products, SalesChannelContext $context): CategoryCollection
    {
        $categoryIds = array_values(array_unique(array_merge(
            ...array_values($products->map(static fn (ProductEntity $product): array => $product->getCategoryIds() ?? [])),
        )));
        if ($categoryIds === []) {
            return new CategoryCollection();
        }

        $salesChannel = $context->getSalesChannel();
        $rootIds = array_filter([
            $salesChannel->getNavigationCategoryId(),
            $salesChannel->getServiceCategoryId(),
            $salesChannel->getFooterCategoryId(),
        ]);

        $criteria = new Criteria($categoryIds);
        $criteria->addFilter(
            new EqualsFilter('active', true),
            new EqualsFilter('visible', true),
            new OrFilter(array_map(static fn (string $id): ContainsFilter => new ContainsFilter('path', '|' . $id . '|'), $rootIds)),
        );

        $categories = $this->categoryRepository->search($criteria, $context->getContext())->getEntities();
        \assert($categories instanceof CategoryCollection);

        return $categories;
    }

    private function seoCategory(ProductEntity $product, CategoryCollection $categories, SalesChannelContext $context): ?CategoryEntity
    {
        $categoryIds = $product->getCategoryIds() ?? [];
        if ($categoryIds === []) {
            return $this->breadcrumbBuilder->getProductSeoCategory($product, $context);
        }

        $candidates = $categories->getList($categoryIds);
        $mainCategoryId = $product->getMainCategories()?->filterBySalesChannelId($context->getSalesChannelId())->first()?->getCategoryId();
        if ($mainCategoryId !== null && $candidates->has($mainCategoryId)) {
            return $candidates->get($mainCategoryId);
        }

        $candidates->sort(static fn (CategoryEntity $a, CategoryEntity $b): int => $b->getLevel() <=> $a->getLevel());

        return $candidates->first();
    }
}
