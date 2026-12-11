<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Message;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

final class SendMissingPurchaseMessage implements AsyncMessageInterface
{
    public function __construct(
        public readonly string $orderId,
    ) {
    }
}
