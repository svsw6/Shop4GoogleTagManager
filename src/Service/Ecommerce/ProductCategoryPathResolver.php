<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shopware\Core\Content\Category\Service\CategoryBreadcrumbBuilder;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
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

        $products = $this->productRepository->search(new Criteria($productIds), $context->getContext())->getEntities();
        foreach ($products as $product) {
            $paths[$product->getId()] = CategoryPath::fromCategory(
                $this->breadcrumbBuilder->getProductSeoCategory($product, $context),
                $rootCategoryId,
            );
        }

        return $paths;
    }
}
