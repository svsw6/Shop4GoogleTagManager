<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Service\PendingEventStore;
use Shop4GoogleTagManager\Service\StorefrontRequest;
use Shopware\Core\PlatformRequest;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class PendingEventCookieSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly PendingEventStore $pendingEventStore,
        private readonly ConsentService $consentService,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::RESPONSE => ['onResponse', -10],
        ];
    }

    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !StorefrontRequest::isStorefront($request) || StorefrontRequest::isCacheable($request)) {
            return;
        }

        $shouldFlag = $this->pendingEventStore->hasPending() && $this->mayStoreFlag($request);
        $isFlagged = $request->cookies->get(PendingEventStore::FLAG_COOKIE) === '1';

        if ($shouldFlag === $isFlagged) {
            return;
        }

        $event->getResponse()->headers->setCookie($this->cookie($request, $shouldFlag));
    }

    private function mayStoreFlag(Request $request): bool
    {
        $salesChannelId = $request->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_ID);

        return $this->consentService->isAnalyticsGranted($request, \is_string($salesChannelId) ? $salesChannelId : null);
    }

    private function cookie(Request $request, bool $flagged): Cookie
    {
        return new Cookie(
            PendingEventStore::FLAG_COOKIE,
            $flagged ? '1' : '',
            $flagged ? 0 : 1,
            '/',
            null,
            $request->isSecure(),
            false,
            false,
            Cookie::SAMESITE_LAX,
        );
    }
}
