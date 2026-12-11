<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Twig;

use Shop4GoogleTagManager\Service\Ecommerce\ItemFactory;
use Shop4GoogleTagManager\Service\Ecommerce\LineItemMapper;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class GtmTwigExtension extends AbstractExtension
{
    private const JSON_FLAGS = \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_QUOT | \JSON_HEX_APOS | \JSON_THROW_ON_ERROR;

    public function __construct(
        private readonly ItemFactory $itemFactory,
        private readonly LineItemMapper $lineItemMapper,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('s4gtm_item_json', $this->renderItemJson(...)),
            new TwigFunction('s4gtm_line_item_json', $this->renderLineItemJson(...)),
        ];
    }

    public function renderItemJson(
        ?SalesChannelProductEntity $product,
        int $quantity = 1,
        ?string $rootCategoryId = null,
    ): string {
        if ($product === null) {
            return '{}';
        }

        return json_encode($this->itemFactory->fromProduct($product, $quantity, null, $rootCategoryId), self::JSON_FLAGS);
    }

    public function renderLineItemJson(mixed $lineItem, mixed $context): ?string
    {
        if (!$lineItem instanceof LineItem || !$context instanceof SalesChannelContext || $lineItem->getPrice() === null) {
            return null;
        }

        return json_encode($this->lineItemMapper->mapCartItems([$lineItem], $context)[0], self::JSON_FLAGS);
    }
}
