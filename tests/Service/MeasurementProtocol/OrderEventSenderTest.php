<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\MeasurementProtocol;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\Ecommerce\OrderDataBuilder;
use Shop4GoogleTagManager\Service\MeasurementProtocol\ClientIdentity;
use Shop4GoogleTagManager\Service\MeasurementProtocol\MeasurementProtocolClient;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderEventSender;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderTrackingState;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderTrackingStore;
use Shop4GoogleTagManager\Service\StandardEventDecorator;
use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shop4GoogleTagManager\Tests\Support\BuildsConfigService;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SalesChannel\Context\SalesChannelContextRestorer;

class OrderEventSenderTest extends TestCase
{
    use BuildsConfigService;
    use BuildsContexts;

    private OrderTrackingStore&MockObject $store;

    private MeasurementProtocolClient&MockObject $client;

    private OrderEventSender $sender;

    public function testPurchaseIsSentAndTheOrderIsMarkedAfterSuccess(): void
    {
        $this->arrange($this->order(new OrderTrackingState(new ClientIdentity('1.2'))), true);
        $this->client->expects(static::once())->method('send')->willReturn(true);
        $this->store->expects(static::once())->method('save')->with(
            'order-1',
            static::callback(static fn (OrderTrackingState $state): bool => $state->purchaseTracked && !$state->refundSent),
        );

        $this->sender->sendMissingPurchase('order-1', Context::createDefaultContext());
    }

    public function testPurchaseIsNotMarkedWhenSendingFails(): void
    {
        $this->arrange($this->order(new OrderTrackingState(new ClientIdentity('1.2'))), false);
        $this->client->expects(static::once())->method('send')->willReturn(false);
        $this->store->expects(static::never())->method('save');

        $this->sender->sendMissingPurchase('order-1', Context::createDefaultContext());
    }

    public function testPurchaseIsSkippedWhenAlreadyTracked(): void
    {
        $this->arrange($this->order((new OrderTrackingState(new ClientIdentity('1.2')))->withPurchaseTracked()), true);
        $this->client->expects(static::never())->method('send');

        $this->sender->sendMissingPurchase('order-1', Context::createDefaultContext());
    }

    public function testPurchaseIsSkippedWithoutStoredIdentity(): void
    {
        $this->arrange($this->order(new OrderTrackingState()), true);
        $this->client->expects(static::never())->method('send');

        $this->sender->sendMissingPurchase('order-1', Context::createDefaultContext());
    }

    public function testPurchaseIsSkippedWhenTheFeatureIsOff(): void
    {
        $this->arrange($this->order(new OrderTrackingState(new ClientIdentity('1.2'))), true, ['serverSidePurchase' => false]);
        $this->client->expects(static::never())->method('send');

        $this->sender->sendMissingPurchase('order-1', Context::createDefaultContext());
    }

    public function testPurchaseIsSkippedForUnknownOrders(): void
    {
        $this->arrange(null, true);
        $this->client->expects(static::never())->method('send');

        $this->sender->sendMissingPurchase('order-1', Context::createDefaultContext());
    }

    public function testRefundIsSentOnlyAfterATrackedPurchaseAndMarksTheState(): void
    {
        $tracked = (new OrderTrackingState(new ClientIdentity('1.2')))->withPurchaseTracked();
        $this->arrange($this->order($tracked), true);
        $this->client->expects(static::once())->method('send')->with(
            static::anything(),
            static::anything(),
            static::callback(static fn (DataLayerEvent $event): bool => $event->event === 'refund'),
        )->willReturn(true);
        $this->store->expects(static::once())->method('save')->with(
            'order-1',
            static::callback(static fn (OrderTrackingState $state): bool => $state->refundSent && $state->purchaseTracked),
        );

        $this->sender->sendRefund('order-1', Context::createDefaultContext());
    }

    public function testRefundIsSkippedWhenThePurchaseWasNeverTracked(): void
    {
        $this->arrange($this->order(new OrderTrackingState(new ClientIdentity('1.2'))), true);
        $this->client->expects(static::never())->method('send');

        $this->sender->sendRefund('order-1', Context::createDefaultContext());
    }

    public function testRefundIsSentOnlyOnce(): void
    {
        $sent = (new OrderTrackingState(new ClientIdentity('1.2')))->withPurchaseTracked()->withRefundSent();
        $this->arrange($this->order($sent), true);
        $this->client->expects(static::never())->method('send');

        $this->sender->sendRefund('order-1', Context::createDefaultContext());
    }

    public function testRefundIsSkippedWhenRefundTrackingIsOff(): void
    {
        $tracked = (new OrderTrackingState(new ClientIdentity('1.2')))->withPurchaseTracked();
        $this->arrange($this->order($tracked), true, ['trackRefunds' => false]);
        $this->client->expects(static::never())->method('send');

        $this->sender->sendRefund('order-1', Context::createDefaultContext());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function arrange(?OrderEntity $order, bool $sendResult, array $config = []): void
    {
        $this->store = $this->createMock(OrderTrackingStore::class);
        $this->store->method('loadOrder')->willReturn($order);
        $this->store->method('read')->willReturnCallback(
            static fn (OrderEntity $loaded): OrderTrackingState => OrderTrackingState::fromCustomFields($loaded->getCustomFields()),
        );

        $this->client = $this->createMock(MeasurementProtocolClient::class);
        $this->client->method('send')->willReturn($sendResult);

        $builder = $this->createMock(OrderDataBuilder::class);
        $builder->method('buildPurchase')->willReturn(new DataLayerEvent('purchase'));
        $builder->method('buildRefund')->willReturn(new DataLayerEvent('refund'));

        $restorer = $this->createMock(SalesChannelContextRestorer::class);
        $restorer->method('restoreByOrder')->willReturn($this->salesChannelContext());

        $configService = $this->configService([
            'measurementId' => 'G-ABCD1234',
            'apiSecret' => 'secret-value',
            'serverSidePurchase' => true,
            'trackRefunds' => true,
            ...$config,
        ]);

        $this->sender = new OrderEventSender(
            $configService,
            $this->store,
            $builder,
            new StandardEventDecorator($configService),
            $this->client,
            $restorer,
        );
    }

    private function order(OrderTrackingState $state): OrderEntity
    {
        $order = new OrderEntity();
        $order->setId('order-1');
        $order->setSalesChannelId('sc-1');
        $order->setCustomFields([OrderTrackingState::CUSTOM_FIELD => $state->toCustomField()]);

        return $order;
    }
}
