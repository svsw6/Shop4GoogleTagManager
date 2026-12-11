<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service;

use Shop4GoogleTagManager\Struct\DataLayerEvent;

class StandardEventDecorator
{
    public function __construct(
        private readonly ConfigService $configService,
    ) {
    }

    public function apply(DataLayerEvent $event, ?string $salesChannelId): DataLayerEvent
    {
        $override = $this->configService->getStandardEventOverride($event->event, $salesChannelId);

        $payload = array_diff_key($override['payload'], array_flip(PayloadValidator::RESERVED_KEYS));

        return $event->with(
            $override['ga4Event'] !== '' ? $override['ga4Event'] : $event->event,
            array_merge($event->data, $payload),
        );
    }
}
