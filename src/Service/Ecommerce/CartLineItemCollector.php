<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItem\LineItemCollection;

class CartLineItemCollector
{
    /**
     * @return list<LineItem>
     */
    public function collect(LineItemCollection $lineItems): array
    {
        $collected = [];
        foreach ($lineItems as $lineItem) {
            if ($lineItem->isGood()) {
                array_push($collected, ...$this->resolve($lineItem));
            }
        }

        return $collected;
    }

    /**
     * @return list<LineItem>
     */
    private function resolve(LineItem $lineItem): array
    {
        if ($lineItem->getType() === LineItem::PRODUCT_LINE_ITEM_TYPE) {
            return [$lineItem];
        }

        $products = $this->products($lineItem->getChildren());

        return $products === [] ? [$lineItem] : $products;
    }

    /**
     * @return list<LineItem>
     */
    private function products(LineItemCollection $children): array
    {
        $products = [];
        foreach ($children as $child) {
            if ($child->getType() === LineItem::PRODUCT_LINE_ITEM_TYPE) {
                $products[] = $child;

                continue;
            }
            array_push($products, ...$this->products($child->getChildren()));
        }

        return $products;
    }
}
