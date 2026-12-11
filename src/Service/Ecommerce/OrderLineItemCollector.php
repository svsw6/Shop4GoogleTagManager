<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;

class OrderLineItemCollector
{
    /**
     * @return list<OrderLineItemEntity>
     */
    public function collect(OrderEntity $order): array
    {
        $childrenByParent = $this->groupByParent($order);

        $collected = [];
        foreach ($childrenByParent[''] ?? [] as $lineItem) {
            if ($lineItem->getGood()) {
                array_push($collected, ...$this->resolve($lineItem, $childrenByParent));
            }
        }

        return $collected;
    }

    /**
     * @return array<string, list<OrderLineItemEntity>>
     */
    private function groupByParent(OrderEntity $order): array
    {
        $grouped = [];
        foreach ($order->getLineItems() ?? [] as $lineItem) {
            $grouped[$lineItem->getParentId() ?? ''][] = $lineItem;
        }

        return $grouped;
    }

    /**
     * @param array<string, list<OrderLineItemEntity>> $childrenByParent
     *
     * @return list<OrderLineItemEntity>
     */
    private function resolve(OrderLineItemEntity $lineItem, array $childrenByParent): array
    {
        if ($lineItem->getType() === LineItem::PRODUCT_LINE_ITEM_TYPE) {
            return [$lineItem];
        }

        $products = $this->products($lineItem->getId(), $childrenByParent);

        return $products === [] ? [$lineItem] : $products;
    }

    /**
     * @param array<string, list<OrderLineItemEntity>> $childrenByParent
     *
     * @return list<OrderLineItemEntity>
     */
    private function products(string $parentId, array $childrenByParent): array
    {
        $products = [];
        foreach ($childrenByParent[$parentId] ?? [] as $child) {
            if ($child->getType() === LineItem::PRODUCT_LINE_ITEM_TYPE) {
                $products[] = $child;

                continue;
            }
            array_push($products, ...$this->products($child->getId(), $childrenByParent));
        }

        return $products;
    }
}
