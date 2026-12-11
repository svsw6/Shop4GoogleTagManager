<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class ProductDataBuilder
{
    public const SEARCH_LIST_ID = 'search_results';
    public const SEARCH_LIST_NAME = 'Search results';

    public function __construct(
        private readonly ItemFactory $itemFactory,
    ) {
    }

    public function buildViewItem(SalesChannelProductEntity $product, SalesChannelContext $context): DataLayerEvent
    {
        $item = $this->itemFactory->fromProduct($product, 1, null, $this->rootCategoryId($context));

        return new DataLayerEvent('view_item', [
            'ecommerce' => [
                'currency' => $context->getCurrency()->getIsoCode(),
                'value' => $item['price'],
                'items' => [$item],
            ],
        ]);
    }

    /**
     * @param list<SalesChannelProductEntity> $products
     */
    public function buildViewItemList(
        array $products,
        SalesChannelContext $context,
        string $listId,
        string $listName,
        int $startIndex = 0,
        ?string $itemCategory = null,
    ): DataLayerEvent {
        $rootCategoryId = $this->rootCategoryId($context);

        $items = [];
        foreach (array_values($products) as $offset => $product) {
            $item = $this->itemFactory->fromProduct($product, 1, $startIndex + $offset, $rootCategoryId);
            $item['item_list_id'] = $listId;
            $item['item_list_name'] = $listName;

            if ($itemCategory !== null && $itemCategory !== '') {
                $item['item_category'] ??= $itemCategory;
            }
            $items[] = $item;
        }

        return new DataLayerEvent('view_item_list', [
            'ecommerce' => [
                'currency' => $context->getCurrency()->getIsoCode(),
                'item_list_id' => $listId,
                'item_list_name' => $listName,
                'items' => $items,
            ],
        ]);
    }

    /**
     * @param list<SalesChannelProductEntity> $products
     */
    public function buildSearchResults(array $products, SalesChannelContext $context, int $startIndex = 0): DataLayerEvent
    {
        return $this->buildViewItemList($products, $context, self::SEARCH_LIST_ID, self::SEARCH_LIST_NAME, $startIndex);
    }

    public function buildSearch(string $searchTerm, bool $includeSearchTerm = true): DataLayerEvent
    {
        return new DataLayerEvent('search', $includeSearchTerm ? ['search_term' => $searchTerm] : []);
    }

    private function rootCategoryId(SalesChannelContext $context): string
    {
        return $context->getSalesChannel()->getNavigationCategoryId();
    }
}
