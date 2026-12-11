<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Service\CustomEventService;
use Shop4GoogleTagManager\Service\Ecommerce\OrderDataBuilder;
use Shop4GoogleTagManager\Service\EnhancedConversionBuilder;
use Shop4GoogleTagManager\Service\GtmEventCatalog;
use Shop4GoogleTagManager\Service\StandardEventDecorator;
use Shop4GoogleTagManager\Struct\GtmPageExtension;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Checkout\Finish\CheckoutFinishPageLoadedEvent;

class FinishPageSubscriber extends AbstractGtmPageSubscriber
{
    public function __construct(
        ConfigService $configService,
        CustomEventService $customEventService,
        StandardEventDecorator $standardEventDecorator,
        LoggerInterface $logger,
        private readonly OrderDataBuilder $orderDataBuilder,
        private readonly EnhancedConversionBuilder $enhancedConversionBuilder,
        private readonly ConsentService $consentService,
    ) {
        parent::__construct($configService, $customEventService, $standardEventDecorator, $logger);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutFinishPageLoadedEvent::class => 'onFinishPage',
        ];
    }

    public function onFinishPage(CheckoutFinishPageLoadedEvent $event): void
    {
        $order = $event->getPage()->getOrder();
        $request = $event->getRequest();

        $this->track($event, GtmEventCatalog::CONTEXT_PURCHASE, function (GtmPageExtension $extension, SalesChannelContext $context) use ($order, $request): void {
            $config = $this->config($context);

            if ($config->checkoutTracking && $this->isEventEnabled('purchase', $context)) {
                $extension->addEvent($this->decorate($this->orderDataBuilder->buildPurchase($order, $context), $context));
            }

            if ($this->consentService->isMarketingGranted($request, $context->getSalesChannelId())) {
                $extension->setEnhancedConversion($this->enhancedConversionBuilder->fromOrder($order, $config));
            }
        });
    }
}
