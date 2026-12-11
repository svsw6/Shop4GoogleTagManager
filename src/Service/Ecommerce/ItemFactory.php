<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;

class ItemFactory
{
    use RoundsMonetaryValues;

    public const MAX_CATEGORY_LEVELS = CategoryPath::MAX_LEVELS;

    /**
     * @return array<string, mixed>
     */
    public function fromProduct(
        SalesChannelProductEntity $product,
        int $quantity = 1,
        ?int $index = null,
        ?string $rootCategoryId = null,
    ): array {
        $price = $product->getCalculatedPrice();
        $manufacturer = $product->getManufacturer();
        $category = $product->getSeoCategory() ?? $product->getCategories()?->first();

        $item = $this->build(
            $product->getProductNumber(),
            $product->getTranslation('name') ?? $product->getName(),
            $price->getUnitPrice(),
            $quantity,
            $manufacturer?->getTranslation('name') ?? $manufacturer?->getName(),
            CategoryPath::fromCategory($category, $rootCategoryId),
            $product->getVariation(),
        );

        $listPrice = $price->getListPrice()?->getPrice();
        if ($listPrice !== null && $listPrice > $price->getUnitPrice()) {
            $item['discount'] = $this->round($listPrice - $price->getUnitPrice());
        }

        if ($index !== null) {
            $item['index'] = $index;
        }

        return $item;
    }

    /**
     * @param list<string> $categoryPath
     *
     * @return array<string, mixed>
     */
    public function fromLineItem(LineItem $lineItem, ?string $brand = null, array $categoryPath = []): array
    {
        $payload = $lineItem->getPayload();

        return $this->build(
            $payload['productNumber'] ?? $lineItem->getReferencedId() ?? $lineItem->getId(),
            $lineItem->getLabel(),
            $lineItem->getPrice()?->getUnitPrice() ?? 0.0,
            $lineItem->getQuantity(),
            $brand ?? $this->payloadBrand($payload),
            $categoryPath,
            $this->payloadOptions($payload),
        );
    }

    /**
     * @param list<string> $categoryPath
     *
     * @return array<string, mixed>
     */
    public function fromOrderLineItem(OrderLineItemEntity $lineItem, ?string $brand = null, array $categoryPath = []): array
    {
        $payload = $lineItem->getPayload() ?? [];

        return $this->build(
            $payload['productNumber'] ?? $lineItem->getProductId() ?? $lineItem->getId(),
            $lineItem->getLabel(),
            $lineItem->getUnitPrice(),
            $lineItem->getQuantity(),
            $brand ?? $this->payloadBrand($payload),
            $categoryPath,
            $this->payloadOptions($payload),
        );
    }

    /**
     * @param list<string> $categoryPath
     * @param array<array-key, mixed> $variation
     *
     * @return array<string, mixed>
     */
    private function build(
        string $id,
        ?string $name,
        float $unitPrice,
        int $quantity,
        ?string $brand,
        array $categoryPath,
        array $variation,
    ): array {
        $item = [
            'item_id' => $id,
            'item_name' => $name,
            'price' => $this->round($unitPrice),
            'quantity' => $quantity,
        ];

        if ($brand !== null && $brand !== '') {
            $item['item_brand'] = $brand;
        }

        $item += CategoryPath::toItemFields($categoryPath);

        $variant = $this->formatVariation($variation);
        if ($variant !== null) {
            $item['item_variant'] = $variant;
        }

        return $item;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function payloadBrand(array $payload): ?string
    {
        return isset($payload['manufacturerName']) ? (string) $payload['manufacturerName'] : null;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<array-key, mixed>
     */
    private function payloadOptions(array $payload): array
    {
        return \is_array($payload['options'] ?? null) ? $payload['options'] : [];
    }

    /**
     * @param array<array-key, mixed> $variation
     */
    private function formatVariation(array $variation): ?string
    {
        $parts = [];
        foreach ($variation as $option) {
            if (isset($option['group'], $option['option'])) {
                $parts[] = $option['group'] . ': ' . $option['option'];
            }
        }

        return $parts === [] ? null : implode(', ', $parts);
    }
}
