<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;

class LineItemMapper
{
    public function __construct(
        private readonly ItemFactory $itemFactory,
        private readonly ManufacturerNameResolver $manufacturerNameResolver,
        private readonly ProductCategoryPathResolver $categoryPathResolver,
    ) {
    }

    /**
     * @param list<LineItem> $lineItems
     *
     * @return list<array<string, mixed>>
     */
    public function mapCartItems(array $lineItems, SalesChannelContext $context): array
    {
        return $this->map(
            $lineItems,
            $context,
            static fn (LineItem $lineItem): ?string => $lineItem->getPayload()['manufacturerId'] ?? null,
            static fn (LineItem $lineItem): ?string => $lineItem->getType() === LineItem::PRODUCT_LINE_ITEM_TYPE
                ? $lineItem->getReferencedId()
                : null,
            $this->itemFactory->fromLineItem(...),
        );
    }

    /**
     * @param list<OrderLineItemEntity> $lineItems
     *
     * @return list<array<string, mixed>>
     */
    public function mapOrderItems(array $lineItems, SalesChannelContext $context): array
    {
        return $this->map(
            $lineItems,
            $context,
            static fn (OrderLineItemEntity $lineItem): ?string => ($lineItem->getPayload() ?? [])['manufacturerId'] ?? null,
            static fn (OrderLineItemEntity $lineItem): ?string => $lineItem->getProductId(),
            $this->itemFactory->fromOrderLineItem(...),
        );
    }

    /**
     * @template T of LineItem|OrderLineItemEntity
     *
     * @param list<T> $lineItems
     * @param callable(T): ?string $manufacturerId
     * @param callable(T): ?string $productId
     * @param callable(T, ?string, list<string>): array<string, mixed> $toItem
     *
     * @return list<array<string, mixed>>
     */
    private function map(
        array $lineItems,
        SalesChannelContext $context,
        callable $manufacturerId,
        callable $productId,
        callable $toItem,
    ): array {
        $brands = $this->manufacturerNameResolver->resolve(array_map($manufacturerId, $lineItems), $context->getContext());
        $categoryPaths = $this->categoryPathResolver->resolve(array_map($productId, $lineItems), $context);

        $items = [];
        foreach ($lineItems as $lineItem) {
            $items[] = $toItem(
                $lineItem,
                $brands[$manufacturerId($lineItem) ?? ''] ?? null,
                $categoryPaths[$productId($lineItem) ?? ''] ?? [],
            );
        }

        return $items;
    }
}
