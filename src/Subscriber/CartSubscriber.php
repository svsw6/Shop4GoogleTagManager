<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\Ecommerce\CartDataBuilder;
use Shop4GoogleTagManager\Service\PendingEventStore;
use Shop4GoogleTagManager\Service\StandardEventDecorator;
use Shop4GoogleTagManager\Service\StorefrontRequest;
use Shopware\Core\Checkout\Cart\Event\AfterLineItemAddedEvent;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class CartSubscriber implements EventSubscriberInterface
{
    private const ROUTE_ADD_BY_NUMBER = 'frontend.checkout.product.add-by-number';
    private const ROUTE_ADD_LINE_ITEMS = 'frontend.checkout.line-item.add';

    public function __construct(
        private readonly ConfigService $configService,
        private readonly CartDataBuilder $cartDataBuilder,
        private readonly PendingEventStore $pendingEventStore,
        private readonly StandardEventDecorator $standardEventDecorator,
        private readonly RequestStack $requestStack,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            AfterLineItemAddedEvent::class => 'onLineItemsAdded',
        ];
    }

    public function onLineItemsAdded(AfterLineItemAddedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $salesChannelId = $context->getSalesChannelId();

        try {
            if (!$this->isTrackedServerSide() || !$this->isEnabled($salesChannelId)) {
                return;
            }

            $added = array_values(array_filter(array_map(
                static fn (LineItem $lineItem): ?LineItem => $event->getCart()->get($lineItem->getId()),
                $event->getLineItems(),
            )));
            if ($added === []) {
                return;
            }

            $this->pendingEventStore->add($this->standardEventDecorator->apply(
                $this->cartDataBuilder->buildAddToCart($added, $context, $this->quantities($event->getLineItems())),
                $salesChannelId,
            ));
        } catch (\Throwable $exception) {
            $this->logger->error('s4gtm: queueing add_to_cart failed', ['exception' => $exception->getMessage()]);
        }
    }

    /**
     * @param array<LineItem> $lineItems
     *
     * @return array<string, int>
     */
    private function quantities(array $lineItems): array
    {
        $quantities = [];
        foreach ($lineItems as $lineItem) {
            $quantities[$lineItem->getId()] = $lineItem->getQuantity();
        }

        return $quantities;
    }

    private function isEnabled(string $salesChannelId): bool
    {
        return $this->configService->getConfig($salesChannelId)->tracksEvents()
            && $this->configService->isStandardEventEnabled('add_to_cart', $salesChannelId);
    }

    private function isTrackedServerSide(): bool
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null) {
            return false;
        }

        return match (StorefrontRequest::route($request)) {
            self::ROUTE_ADD_BY_NUMBER => true,
            self::ROUTE_ADD_LINE_ITEMS => $this->postedLineItemCount($request) > 1,
            default => false,
        };
    }

    private function postedLineItemCount(Request $request): int
    {
        $lineItems = $request->request->all()['lineItems'] ?? [];

        return \is_array($lineItems) ? \count($lineItems) : 0;
    }
}
