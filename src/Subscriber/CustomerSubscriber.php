<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Psr\Log\LoggerInterface;
use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\PendingEventStore;
use Shop4GoogleTagManager\Service\StandardEventDecorator;
use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerLoginEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerLogoutEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerRegisterEvent;
use Shopware\Core\Content\Newsletter\Event\NewsletterConfirmEvent;
use Shopware\Core\Content\Newsletter\SalesChannel\NewsletterSubscribeRoute;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class CustomerSubscriber implements EventSubscriberInterface
{
    private const METHOD_SHOPWARE = 'shopware';
    private const METHOD_DIRECT = 'direct';
    private const METHOD_DOUBLE_OPT_IN = 'double-opt-in';

    public function __construct(
        private readonly ConfigService $configService,
        private readonly PendingEventStore $pendingEventStore,
        private readonly StandardEventDecorator $standardEventDecorator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CustomerLoginEvent::class => 'onLogin',
            CustomerLogoutEvent::class => 'onLogout',
            CustomerRegisterEvent::class => 'onRegister',
            NewsletterConfirmEvent::class => 'onNewsletterConfirm',
        ];
    }

    public function onLogin(CustomerLoginEvent $event): void
    {
        if ($event->getCustomer()->getGuest()) {
            return;
        }

        $this->queue(new DataLayerEvent('login', ['method' => self::METHOD_SHOPWARE]), $event->getSalesChannelId());
    }

    public function onLogout(CustomerLogoutEvent $event): void
    {
        if ($event->getCustomer()->getGuest()) {
            return;
        }

        $this->queue(new DataLayerEvent('logout'), $event->getSalesChannelId());
    }

    public function onRegister(CustomerRegisterEvent $event): void
    {
        if ($event->getCustomer()->getGuest()) {
            return;
        }

        $this->queue(new DataLayerEvent('sign_up', ['method' => self::METHOD_SHOPWARE]), $event->getSalesChannelId());
    }

    public function onNewsletterConfirm(NewsletterConfirmEvent $event): void
    {
        if (!$this->configService->getConfig($event->getSalesChannelId())->trackNewsletter) {
            return;
        }

        $isDirect = $event->getNewsletterRecipient()->getStatus() === NewsletterSubscribeRoute::STATUS_DIRECT;

        $this->queue(
            new DataLayerEvent('newsletter_signup', ['method' => $isDirect ? self::METHOD_DIRECT : self::METHOD_DOUBLE_OPT_IN]),
            $event->getSalesChannelId(),
        );
    }

    private function queue(DataLayerEvent $event, string $salesChannelId): void
    {
        try {
            if (!$this->configService->getConfig($salesChannelId)->tracksEvents()
                || !$this->configService->isStandardEventEnabled($event->event, $salesChannelId)
            ) {
                return;
            }

            $this->pendingEventStore->add($this->standardEventDecorator->apply($event, $salesChannelId));
        } catch (\Throwable $exception) {
            $this->logger->error('s4gtm: queueing ' . $event->event . ' failed', [
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
