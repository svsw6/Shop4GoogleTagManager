<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Message;

use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderEventSender;
use Shopware\Core\Framework\Context;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class SendMissingPurchaseHandler
{
    public function __construct(
        private readonly OrderEventSender $orderEventSender,
    ) {
    }

    public function __invoke(SendMissingPurchaseMessage $message): void
    {
        $this->orderEventSender->sendMissingPurchase($message->orderId, Context::createCLIContext());
    }
}
