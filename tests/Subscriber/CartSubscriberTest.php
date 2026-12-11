<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Subscriber;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shop4GoogleTagManager\Service\Ecommerce\CartDataBuilder;
use Shop4GoogleTagManager\Service\Ecommerce\CartLineItemCollector;
use Shop4GoogleTagManager\Service\PendingEventStore;
use Shop4GoogleTagManager\Service\StandardEventDecorator;
use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shop4GoogleTagManager\Subscriber\CartSubscriber;
use Shop4GoogleTagManager\Tests\Support\BuildsConfigService;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shop4GoogleTagManager\Tests\Support\BuildsLineItemMapper;
use Shop4GoogleTagManager\Tests\Support\LineItemFixtures;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\Event\AfterLineItemAddedEvent;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Cart\LineItem\LineItemCollection;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class CartSubscriberTest extends TestCase
{
    use BuildsConfigService;
    use BuildsContexts;
    use BuildsLineItemMapper;

    public function testAddByNumberRouteQueuesAddToCart(): void
    {
        $queued = $this->add($this->request('frontend.checkout.product.add-by-number'), [$this->item('a')]);

        static::assertCount(1, $queued);
        static::assertSame('add_to_cart', $queued[0]['event']);
        static::assertCount(1, $queued[0]['ecommerce']['items']);
    }

    public function testLineItemAddRouteQueuesOnlyForMultipleLineItems(): void
    {
        $single = $this->request('frontend.checkout.line-item.add', ['lineItems' => ['a' => []]]);
        $multiple = $this->request('frontend.checkout.line-item.add', ['lineItems' => ['a' => [], 'b' => []]]);

        static::assertSame([], $this->add($single, [$this->item('a')]));
        static::assertCount(1, $this->add($multiple, [$this->item('a'), $this->item('b')]));
    }

    public function testLineItemAddRouteWithoutPostedLineItemsIsIgnored(): void
    {
        static::assertSame([], $this->add($this->request('frontend.checkout.line-item.add'), [$this->item('a')]));
    }

    public function testOtherRoutesAreLeftToTheClientSideTracking(): void
    {
        static::assertSame([], $this->add($this->request('frontend.account.home.page'), [$this->item('a')]));
        static::assertSame([], $this->add(null, [$this->item('a')]));
    }

    public function testItemsAreReadFromTheCalculatedCart(): void
    {
        $request = $this->request('frontend.checkout.product.add-by-number');

        $queued = $this->add($request, [$this->item('a', 1), $this->item('gone', 1)], cartContains: ['a']);

        static::assertCount(1, $queued[0]['ecommerce']['items']);
    }

    public function testNothingIsQueuedWhenAllAddedItemsAreMissingFromTheCart(): void
    {
        $request = $this->request('frontend.checkout.product.add-by-number');

        static::assertSame([], $this->add($request, [$this->item('gone')], cartContains: []));
    }

    public function testNothingIsQueuedWhenTrackingOrTheStandardEventIsOff(): void
    {
        $request = $this->request('frontend.checkout.product.add-by-number');

        static::assertSame([], $this->add($request, [$this->item('a')], config: ['dataLayerEnabled' => false]));
        static::assertSame([], $this->add($request, [$this->item('a')], standardEventsEnabled: false));
    }

    /**
     * @param list<LineItem> $added
     * @param list<string>|null $cartContains
     * @param array<string, mixed> $config
     * @return list<array<string, mixed>>
     */
    private function add(?Request $request, array $added, ?array $cartContains = null, array $config = [], bool $standardEventsEnabled = true): array
    {
        $queued = [];
        $store = $this->createMock(PendingEventStore::class);
        $store->method('add')->willReturnCallback(static function (DataLayerEvent $event) use (&$queued): void {
            $queued[] = $event->jsonSerialize();
        });

        $requestStack = new RequestStack();
        if ($request !== null) {
            $requestStack->push($request);
        }

        $configService = $this->configService($config, $standardEventsEnabled);
        $subscriber = new CartSubscriber(
            $configService,
            new CartDataBuilder(new CartLineItemCollector(), $this->lineItemMapper()),
            $store,
            new StandardEventDecorator($configService),
            $requestStack,
            new NullLogger(),
        );

        $cart = new Cart('token');
        $cart->setLineItems(new LineItemCollection(array_values(array_filter(
            $added,
            static fn (LineItem $lineItem): bool => $cartContains === null || \in_array($lineItem->getId(), $cartContains, true),
        ))));

        $subscriber->onLineItemsAdded(new AfterLineItemAddedEvent($added, $cart, $this->salesChannelContext()));

        return $queued;
    }

    private function item(string $id, int $quantity = 1): LineItem
    {
        return LineItemFixtures::cartItem($id, quantity: $quantity);
    }

    /**
     * @param array<string, mixed> $post
     */
    private function request(string $route, array $post = []): Request
    {
        $request = new Request([], $post);
        $request->attributes->set('_route', $route);

        return $request;
    }
}
