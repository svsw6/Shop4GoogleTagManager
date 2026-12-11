<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Message\SendMissingPurchaseMessage;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\MeasurementProtocol\ClientIdentityReader;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderEventSender;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderTrackingState;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderTrackingStore;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Order\Event\OrderStateMachineStateChangeEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

class OrderTrackingSubscriber implements EventSubscriberInterface
{
    private const PURCHASE_FALLBACK_DELAY_MS = 30 * 60 * 1000;

    public function __construct(
        private readonly ConfigService $configService,
        private readonly ClientIdentityReader $identityReader,
        private readonly OrderTrackingStore $trackingStore,
        private readonly OrderEventSender $orderEventSender,
        private readonly MessageBusInterface $messageBus,
        private readonly RequestStack $requestStack,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutOrderPlacedEvent::class => 'onOrderPlaced',
            'state_enter.order_transaction.state.refunded' => 'onRefund',
            'state_enter.order.state.cancelled' => 'onRefund',
        ];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $this->guard('storing the analytics client of an order', function () use ($event): void {
            $config = $this->configService->getConfig($event->getSalesChannelId());
            $request = $this->requestStack->getMainRequest();
            if ($request === null || !$config->measurementProtocolReady()) {
                return;
            }

            $identity = $this->identityReader->read($request, $config, $event->getSalesChannelId());
            if ($identity === null) {
                return;
            }

            $this->trackingStore->save($event->getOrderId(), (new OrderTrackingState())->withIdentity($identity), $event->getContext());

            if ($config->sendsServerSidePurchase()) {
                $this->messageBus->dispatch(
                    new SendMissingPurchaseMessage($event->getOrderId()),
                    [new DelayStamp(self::PURCHASE_FALLBACK_DELAY_MS)],
                );
            }
        });
    }

    public function onRefund(OrderStateMachineStateChangeEvent $event): void
    {
        $this->guard('sending a refund', function () use ($event): void {
            $this->orderEventSender->sendRefund($event->getOrderId(), $event->getContext());
        });
    }

    private function guard(string $action, callable $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $exception) {
            $this->logger->error('s4gtm: ' . $action . ' failed', ['exception' => $exception->getMessage()]);
        }
    }
}
