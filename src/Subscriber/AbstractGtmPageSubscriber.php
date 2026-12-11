<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\CustomEventService;
use Shop4GoogleTagManager\Service\StandardEventDecorator;
use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shop4GoogleTagManager\Struct\GtmPageExtension;
use Shop4GoogleTagManager\Struct\PluginConfig;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\PageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

abstract class AbstractGtmPageSubscriber implements EventSubscriberInterface
{
    public function __construct(
        protected readonly ConfigService $configService,
        protected readonly CustomEventService $customEventService,
        protected readonly StandardEventDecorator $standardEventDecorator,
        protected readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param callable(GtmPageExtension, SalesChannelContext): void $fill
     */
    protected function track(PageLoadedEvent $event, string $eventContext, callable $fill): void
    {
        $context = $event->getSalesChannelContext();
        if (!$this->config($context)->tracksEvents()) {
            return;
        }

        try {
            $extension = new GtmPageExtension();
            $fill($extension, $context);
            $this->appendCustomEvents($extension, $eventContext, $context);

            if ($extension->hasContent()) {
                $event->getPage()->addExtension(GtmPageExtension::EXTENSION_NAME, $extension);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('s4gtm: building events for context "' . $eventContext . '" failed', [
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    protected function config(SalesChannelContext $context): PluginConfig
    {
        return $this->configService->getConfig($context->getSalesChannelId());
    }

    protected function isEventEnabled(string $event, SalesChannelContext $context): bool
    {
        return $this->configService->isStandardEventEnabled($event, $context->getSalesChannelId());
    }

    protected function decorate(DataLayerEvent $event, SalesChannelContext $context): DataLayerEvent
    {
        return $this->standardEventDecorator->apply($event, $context->getSalesChannelId());
    }

    private function appendCustomEvents(GtmPageExtension $extension, string $eventContext, SalesChannelContext $context): void
    {
        $events = $this->customEventService->getEventsForContext(
            $eventContext,
            $context->getSalesChannelId(),
            $context->getContext(),
        );

        foreach ($events as $event) {
            $extension->addEvent($event);
        }
    }
}
