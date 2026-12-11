<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Controller;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Controller\PurchaseTrackedController;
use Shop4GoogleTagManager\Service\MeasurementProtocol\ClientIdentity;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderTrackingState;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderTrackingStore;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shopware\Core\Checkout\Order\OrderEntity;

class PurchaseTrackedControllerTest extends TestCase
{
    use BuildsContexts;

    private OrderTrackingStore&MockObject $store;

    public function testMatchingDeepLinkCodeMarksThePurchaseAsTracked(): void
    {
        $controller = $this->controller($this->order('code-1'), new OrderTrackingState(new ClientIdentity('1.2')));
        $this->store->expects(static::once())->method('save')->with(
            'order-1',
            static::callback(static fn (OrderTrackingState $state): bool => $state->purchaseTracked && $state->identity?->clientId === '1.2'),
        );

        $response = $controller->purchaseTracked('order-1', 'code-1', $this->salesChannelContext());

        static::assertSame('{"tracked":true}', $response->getContent());
        static::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testWrongDeepLinkCodeDoesNotMarkAnything(): void
    {
        $controller = $this->controller($this->order('code-1'), new OrderTrackingState(new ClientIdentity('1.2')));
        $this->store->expects(static::never())->method('save');

        $response = $controller->purchaseTracked('order-1', 'wrong', $this->salesChannelContext());

        static::assertSame('{"tracked":false}', $response->getContent());
    }

    public function testUnknownOrderDoesNotMarkAnything(): void
    {
        $controller = $this->controller(null, new OrderTrackingState());
        $this->store->expects(static::never())->method('save');

        $response = $controller->purchaseTracked('order-1', 'code-1', $this->salesChannelContext());

        static::assertSame('{"tracked":false}', $response->getContent());
    }

    public function testOrderWithoutStoredIdentityIsNotMarked(): void
    {
        $controller = $this->controller($this->order('code-1'), new OrderTrackingState());
        $this->store->expects(static::never())->method('save');

        $response = $controller->purchaseTracked('order-1', 'code-1', $this->salesChannelContext());

        static::assertSame('{"tracked":true}', $response->getContent());
    }

    public function testAlreadyTrackedOrderIsNotSavedAgain(): void
    {
        $state = (new OrderTrackingState(new ClientIdentity('1.2')))->withPurchaseTracked();
        $controller = $this->controller($this->order('code-1'), $state);
        $this->store->expects(static::never())->method('save');

        $controller->purchaseTracked('order-1', 'code-1', $this->salesChannelContext());
    }

    private function controller(?OrderEntity $order, OrderTrackingState $state): PurchaseTrackedController
    {
        $this->store = $this->createMock(OrderTrackingStore::class);
        $this->store->method('loadOrder')->willReturn($order);
        $this->store->method('read')->willReturn($state);

        return new PurchaseTrackedController($this->store);
    }

    private function order(string $deepLinkCode): OrderEntity
    {
        $order = new OrderEntity();
        $order->setId('order-1');
        $order->setDeepLinkCode($deepLinkCode);

        return $order;
    }
}
