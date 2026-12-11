<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\CustomEventService;
use Shop4GoogleTagManager\Service\Ecommerce\ProductDataBuilder;
use Shop4GoogleTagManager\Service\GtmEventCatalog;
use Shop4GoogleTagManager\Service\StandardEventDecorator;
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
        CustomEventService $customEventService,
        StandardEventDecorator $standardEventDecorator,
        LoggerInterface $logger,
        private readonly ProductDataBuilder $productDataBuilder,
    ) {
        parent::__construct($configService, $customEventService, $standardEventDecorator, $logger);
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

        $this->track($event, GtmEventCatalog::CONTEXT_PRODUCT, function (GtmPageExtension $extension, SalesChannelContext $context) use ($product): void {
            if ($this->isEcommerceEventEnabled('view_item', $context)) {
                $extension->addEvent($this->decorate($this->productDataBuilder->buildViewItem($product, $context), $context));
            }
        });
    }

    public function onNavigationPage(NavigationPageLoadedEvent $event): void
    {
        $page = $event->getPage();

        $this->track($event, GtmEventCatalog::CONTEXT_LISTING, function (GtmPageExtension $extension, SalesChannelContext $context) use ($page): void {
            $listing = $this->findListing($page);
            if ($listing === null || $listing->count() === 0 || !$this->isEcommerceEventEnabled('view_item_list', $context)) {
                return;
            }

            $category = $page->getCategory();
            $categoryName = $category?->getTranslation('name') ?? $category?->getName();
            $extension->setListItemCategory($categoryName);

            $extension->addEvent($this->decorate($this->productDataBuilder->buildViewItemList(
                $this->visibleProducts($listing),
                $context,
                $page->getNavigationId() ?? 'category',
                $categoryName ?? $page->getMetaInformation()?->getMetaTitle() ?? 'Category',
                $this->listingOffset($listing),
                $categoryName,
            ), $context));
        });
    }

    public function onSearchPage(SearchPageLoadedEvent $event): void
    {
        $page = $event->getPage();

        $this->track($event, GtmEventCatalog::CONTEXT_SEARCH, function (GtmPageExtension $extension, SalesChannelContext $context) use ($page): void {
            if ($this->isEcommerceEventEnabled('search', $context)) {
                $extension->addEvent($this->decorate(
                    $this->productDataBuilder->buildSearch($page->getSearchTerm(), !$this->config($context)->anonymizeSearchTerm),
                    $context,
                ));
            }

            $listing = $page->getListing();
            if ($listing->count() > 0 && $this->isEcommerceEventEnabled('view_item_list', $context)) {
                $extension->addEvent($this->decorate(
                    $this->productDataBuilder->buildSearchResults($this->visibleProducts($listing), $context, $this->listingOffset($listing)),
                    $context,
                ));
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
        return \array_slice(array_values($listing->getElements()), 0, self::MAX_LIST_ITEMS);
    }

    private function listingOffset(ProductListingResult $listing): int
    {
        return ($listing->getPage() - 1) * ($listing->getLimit() ?? 0);
    }

    private function isEcommerceEventEnabled(string $event, SalesChannelContext $context): bool
    {
        return $this->config($context)->enhancedEcommerce && $this->isEventEnabled($event, $context);
    }
}
