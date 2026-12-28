<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\MeasurementProtocol;

use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;

class OrderTrackingStore
{
    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        private readonly EntityRepository $orderRepository,
    ) {
    }

    public function loadOrder(string $orderId, Context $context): ?OrderEntity
    {
        $criteria = new Criteria([$orderId]);
        $criteria->addAssociation('lineItems');
        $criteria->addAssociation('currency');
        $criteria->addAssociation('orderCustomer');
        $criteria->addAssociation('transactions');
        $criteria->addAssociation('deliveries');
        $criteria->addAssociation('primaryOrderDelivery');

        return $this->orderRepository->search($criteria, $context)->getEntities()->first();
    }

    public function read(OrderEntity $order): OrderTrackingState
    {
        return OrderTrackingState::fromCustomFields($order->getCustomFields());
    }

    public function save(string $orderId, OrderTrackingState $state, Context $context): void
    {
        $this->orderRepository->update([[
            'id' => $orderId,
            'customFields' => [OrderTrackingState::CUSTOM_FIELD => $state->toCustomField()],
        ]], $context);
    }
}
