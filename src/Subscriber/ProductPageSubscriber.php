<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\Ecommerce\ProductDataBuilder;
use Shop4GoogleTagManager\Struct\GtmPageExtension;
use Shopware\Core\Content\Cms\SalesChannel\Struct\ProductListingStruct;
use Shopware\Core\Content\Product\SalesChannel\Listing\ProductListingResult;
use Shopware\Core\Content\Product\SalesChannel\SalesChannelProductEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Navigation\NavigationPage;
use Shopware\Storefront\Page\Navigation\NavigationPageLoadedEvent;
use Shopware\Storefront\Page\Product\ProductPageLoadedEvent;
use Shopware\Storefront\Page\Search\SearchPageLoadedEvent;

class ProductPageSubscriber extends AbstractGtmPageSubscriber
{
    public const MAX_LIST_ITEMS = 24;

    public function __construct(
        ConfigService $configService,
        LoggerInterface $logger,
        private readonly ProductDataBuilder $productDataBuilder,
    ) {
        parent::__construct($configService, $logger);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ProductPageLoadedEvent::class => 'onProductPage',
            NavigationPageLoadedEvent::class => 'onNavigationPage',
            SearchPageLoadedEvent::class => 'onSearchPage',
        ];
    }

    public function onProductPage(ProductPageLoadedEvent $event): void
    {
        $product = $event->getPage()->getProduct();

        $this->track($event, function (GtmPageExtension $extension, SalesChannelContext $context) use ($product): void {
            if ($this->isEventEnabled('view_item', $context)) {
                $extension->addEvent($this->productDataBuilder->buildViewItem($product, $context));
            }
        });
    }

    public function onNavigationPage(NavigationPageLoadedEvent $event): void
    {
        $page = $event->getPage();

        $this->track($event, function (GtmPageExtension $extension, SalesChannelContext $context) use ($page): void {
            $listing = $this->findListing($page);
            if ($listing === null || $listing->getEntities()->count() === 0 || !$this->isEventEnabled('view_item_list', $context)) {
                return;
            }

            $category = $page->getCategory();
            $categoryName = $category?->getTranslation('name') ?? $category?->getName();
            $extension->setListItemCategory($categoryName);

            $extension->addEvent($this->productDataBuilder->buildViewItemList(
                $this->visibleProducts($listing),
                $context,
                $page->getNavigationId() ?? 'category',
                $categoryName ?? $page->getMetaInformation()?->getMetaTitle() ?? 'Category',
                $this->listingOffset($listing),
                $categoryName,
            ));
        });
    }

    public function onSearchPage(SearchPageLoadedEvent $event): void
    {
        $page = $event->getPage();

        $this->track($event, function (GtmPageExtension $extension, SalesChannelContext $context) use ($page): void {
            if ($this->isEventEnabled('search', $context)) {
                $extension->addEvent(
                    $this->productDataBuilder->buildSearch($page->getSearchTerm(), !$this->config($context)->anonymizeSearchTerm),
                );
            }

            $listing = $page->getListing();
            if ($listing->getEntities()->count() > 0 && $this->isEventEnabled('view_item_list', $context)) {
                $extension->addEvent(
                    $this->productDataBuilder->buildSearchResults($this->visibleProducts($listing), $context, $this->listingOffset($listing)),
                );
            }
        });
    }

    private function findListing(NavigationPage $page): ?ProductListingResult
    {
        foreach ($page->getCmsPage()?->getSections() ?? [] as $section) {
            foreach ($section->getBlocks() ?? [] as $block) {
                foreach ($block->getSlots() ?? [] as $slot) {
                    $data = $slot->getData();
                    if ($data instanceof ProductListingStruct && $data->getListing() instanceof ProductListingResult) {
                        return $data->getListing();
                    }
                }
            }
        }

        return null;
    }

    /**
     * @return list<SalesChannelProductEntity>
     */
    private function visibleProducts(ProductListingResult $listing): array
    {
        /** @var list<SalesChannelProductEntity> $products */
        $products = array_values($listing->getEntities()->getElements());

        return \array_slice($products, 0, self::MAX_LIST_ITEMS);
    }

    private function listingOffset(ProductListingResult $listing): int
    {
        return ($listing->getPage() - 1) * ($listing->getLimit() ?? 0);
    }
}
