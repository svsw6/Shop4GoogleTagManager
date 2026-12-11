<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\CustomEventService;
use Shop4GoogleTagManager\Service\Ecommerce\CartDataBuilder;
use Shop4GoogleTagManager\Service\GtmEventCatalog;
use Shop4GoogleTagManager\Service\StandardEventDecorator;
use Shop4GoogleTagManager\Struct\GtmPageExtension;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Page\Checkout\Cart\CheckoutCartPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Confirm\CheckoutConfirmPageLoadedEvent;
use Shopware\Storefront\Page\Checkout\Register\CheckoutRegisterPageLoadedEvent;

class CheckoutPageSubscriber extends AbstractGtmPageSubscriber
{
    public function __construct(
        ConfigService $configService,
        CustomEventService $customEventService,
        StandardEventDecorator $standardEventDecorator,
        LoggerInterface $logger,
        private readonly CartDataBuilder $cartDataBuilder,
    ) {
        parent::__construct($configService, $customEventService, $standardEventDecorator, $logger);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CheckoutCartPageLoadedEvent::class => 'onCartPage',
            CheckoutRegisterPageLoadedEvent::class => 'onRegisterPage',
            CheckoutConfirmPageLoadedEvent::class => 'onConfirmPage',
        ];
    }

    public function onCartPage(CheckoutCartPageLoadedEvent $event): void
    {
        $cart = $event->getPage()->getCart();

        $this->track($event, GtmEventCatalog::CONTEXT_CART, function (GtmPageExtension $extension, SalesChannelContext $context) use ($cart): void {
            if ($this->isCheckoutEventEnabled('view_cart', $context)) {
                $extension->addEvent($this->decorate($this->cartDataBuilder->buildViewCart($cart, $context), $context));
            }
        });
    }

    public function onRegisterPage(CheckoutRegisterPageLoadedEvent $event): void
    {
        $cart = $event->getPage()->getCart();

        $this->track($event, GtmEventCatalog::CONTEXT_CHECKOUT, function (GtmPageExtension $extension, SalesChannelContext $context) use ($cart): void {
            if ($this->isCheckoutEventEnabled('begin_checkout', $context)) {
                $extension->addEvent($this->decorate($this->cartDataBuilder->buildBeginCheckout($cart, $context), $context));
            }
        });
    }

    public function onConfirmPage(CheckoutConfirmPageLoadedEvent $event): void
    {
        $cart = $event->getPage()->getCart();

        $this->track($event, GtmEventCatalog::CONTEXT_CHECKOUT, function (GtmPageExtension $extension, SalesChannelContext $context) use ($cart): void {
            if ($this->isCheckoutEventEnabled('begin_checkout', $context)) {
                $extension->addEvent($this->decorate($this->cartDataBuilder->buildBeginCheckout($cart, $context), $context));
            }
            if ($this->isCheckoutEventEnabled('add_shipping_info', $context)) {
                $extension->addOrderSubmitEvent($this->decorate($this->cartDataBuilder->buildAddShippingInfo($cart, $context), $context));
            }
            if ($this->isCheckoutEventEnabled('add_payment_info', $context)) {
                $extension->addOrderSubmitEvent($this->decorate($this->cartDataBuilder->buildAddPaymentInfo($cart, $context), $context));
            }
        });
    }

    private function isCheckoutEventEnabled(string $event, SalesChannelContext $context): bool
    {
        return $this->config($context)->checkoutTracking && $this->isEventEnabled($event, $context);
    }
}
