<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Support;

use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;

final class LineItemFixtures
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function cartItem(
        string $id,
        string $type = LineItem::PRODUCT_LINE_ITEM_TYPE,
        float $unitPrice = 50.0,
        int $quantity = 1,
        array $payload = [],
        bool $good = true,
    ): LineItem {
        $lineItem = new LineItem($id, $type, $id . '-ref', $quantity);
        $lineItem->setLabel('Label ' . $id);
        $lineItem->setGood($good);
        $lineItem->setPayload($payload);
        $lineItem->setPrice(new CalculatedPrice(
            $unitPrice,
            $unitPrice * $quantity,
            new CalculatedTaxCollection(),
            new TaxRuleCollection(),
            $quantity,
        ));

        return $lineItem;
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function orderItem(
        string $id,
        string $type = LineItem::PRODUCT_LINE_ITEM_TYPE,
        float $unitPrice = 50.0,
        int $quantity = 1,
        ?string $parentId = null,
        bool $good = true,
        array $payload = [],
    ): OrderLineItemEntity {
        $lineItem = new OrderLineItemEntity();
        $lineItem->setId($id);
        $lineItem->setType($type);
        $lineItem->setLabel('Label ' . $id);
        $lineItem->setGood($good);
        $lineItem->setPayload($payload);
        $lineItem->setUnitPrice($unitPrice);
        $lineItem->setTotalPrice($unitPrice * $quantity);
        $lineItem->setQuantity($quantity);
        if ($parentId !== null) {
            $lineItem->setParentId($parentId);
        }

        return $lineItem;
    }
}
