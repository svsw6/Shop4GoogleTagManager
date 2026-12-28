<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\Ecommerce\CartDataBuilder;
use Shop4GoogleTagManager\Struct\GtmPageExtension;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Checkout\Cart\CheckoutCartPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Offcanvas\OffcanvasCartPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Register\CheckoutRegisterPageLoadedEvent;

class CheckoutPageSubscriber extends AbstractGtmPageSubscriber
{
    public function __construct(
        ConfigService $configService,
        LoggerInterface $logger,
        private readonly CartDataBuilder $cartDataBuilder,
    ) {
        parent::__construct($configService, $logger);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutCartPageLoadedEvent::class => [['preloadItems', 10], ['onCartPage']],
            CheckoutRegisterPageLoadedEvent::class => [['preloadItems', 10], ['onRegisterPage']],
            CheckoutConfirmPageLoadedEvent::class => [['preloadItems', 10], ['onConfirmPage']],
            OffcanvasCartPageLoadedEvent::class => 'preloadItems',
        ];
    }

    public function preloadItems(
        CheckoutCartPageLoadedEvent|CheckoutRegisterPageLoadedEvent|CheckoutConfirmPageLoadedEvent|OffcanvasCartPageLoadedEvent $event,
    ): void {
        $context = $event->getSalesChannelContext();
        if (!$this->config($context)->tracksEvents()) {
            return;
        }

        try {
            $this->cartDataBuilder->preloadItems($event->getPage()->getCart(), $context);
        } catch (\Throwable $exception) {
            $this->logger->error('s4gtm: preloading cart items failed', ['exception' => $exception->getMessage()]);
        }
    }

    public function onCartPage(CheckoutCartPageLoadedEvent $event): void
    {
        $cart = $event->getPage()->getCart();

        $this->track($event, function (GtmPageExtension $extension, SalesChannelContext $context) use ($cart): void {
            if ($this->isEventEnabled('view_cart', $context)) {
                $extension->addEvent($this->cartDataBuilder->buildViewCart($cart, $context));
            }
        });
    }

    public function onRegisterPage(CheckoutRegisterPageLoadedEvent $event): void
    {
        $cart = $event->getPage()->getCart();

        $this->track($event, function (GtmPageExtension $extension, SalesChannelContext $context) use ($cart): void {
            if ($this->isEventEnabled('begin_checkout', $context)) {
                $extension->addEvent($this->cartDataBuilder->buildBeginCheckout($cart, $context));
            }
        });
    }

    public function onConfirmPage(CheckoutConfirmPageLoadedEvent $event): void
    {
        $cart = $event->getPage()->getCart();

        $this->track($event, function (GtmPageExtension $extension, SalesChannelContext $context) use ($cart): void {
            if ($this->isEventEnabled('begin_checkout', $context)) {
                $extension->addEvent($this->cartDataBuilder->buildBeginCheckout($cart, $context));
            }
            if ($this->isEventEnabled('add_shipping_info', $context)) {
                $extension->addOrderSubmitEvent($this->cartDataBuilder->buildAddShippingInfo($cart, $context));
            }
            if ($this->isEventEnabled('add_payment_info', $context)) {
                $extension->addOrderSubmitEvent($this->cartDataBuilder->buildAddPaymentInfo($cart, $context));
            }
        });
    }
}
