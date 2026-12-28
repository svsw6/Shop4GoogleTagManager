<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Struct\GtmPageExtension;
use Shop4GoogleTagManager\Struct\PluginConfig;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\PageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

abstract class AbstractGtmPageSubscriber implements EventSubscriberInterface
{
    public function __construct(
        protected readonly ConfigService $configService,
        protected readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param callable(GtmPageExtension, SalesChannelContext): void $fill
     */
    protected function track(PageLoadedEvent $event, callable $fill): void
    {
        $context = $event->getSalesChannelContext();
        if (!$this->config($context)->tracksEvents()) {
            return;
        }

        try {
            $extension = new GtmPageExtension();
            $fill($extension, $context);

            if ($extension->hasContent()) {
                $event->getPage()->addExtension(GtmPageExtension::EXTENSION_NAME, $extension);
            }
        } catch (\Throwable $exception) {
            $this->logger->error('s4gtm: building events for ' . $event::class . ' failed', [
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
}
