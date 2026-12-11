<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service;

use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shop4GoogleTagManager\Struct\PluginConfig;
use Shop4GoogleTagManager\Subscriber\ProductPageSubscriber;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

class GtmRenderContextFactory
{
    private const NONCE_PATTERN = '/^[A-Za-z0-9+\/_-]{8,256}={0,2}$/';
    private const ERROR_VIEW_FRAGMENT = '/page/error/';

    public function __construct(
        private readonly ConfigService $configService,
        private readonly ConsentService $consentService,
        private readonly DataLayerService $dataLayerService,
        private readonly CustomEventService $customEventService,
        private readonly PendingEventStore $pendingEventStore,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(SalesChannelContext $context, Request $request, string $view = ''): array
    {
        $salesChannelId = $context->getSalesChannelId();
        $config = $this->configService->getConfig($salesChannelId);

        return [
            's4gtmConfig' => $config,
            's4gtmConsentDefault' => $this->consentService->getDefaultConsentState($salesChannelId),
            's4gtmConsentMapping' => $this->consentService->getCookieConsentMapping($salesChannelId),
            's4gtmBaseDataLayer' => $this->dataLayerService->buildBaseDataLayer($context, $request->getLocale()),
            's4gtmGlobalEvents' => $this->globalEvents($config, $context, $request),
            's4gtmClientEvents' => $this->configService->getClientEventConfig($salesChannelId),
            's4gtmCspNonce' => $this->cspNonce($request),
            's4gtmNavigationCategoryId' => $context->getSalesChannel()->getNavigationCategoryId(),
            's4gtmPendingCookie' => PendingEventStore::FLAG_COOKIE,
            's4gtmHasPendingEvents' => $this->hasPendingEvents($config, $request, $view),
            's4gtmListMaxItems' => ProductPageSubscriber::MAX_LIST_ITEMS,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function globalEvents(PluginConfig $config, SalesChannelContext $context, Request $request): array
    {
        if (!$config->dataLayerEnabled || $request->isXmlHttpRequest()) {
            return [];
        }

        $events = $this->customEventService->getEventsForContext(
            GtmEventCatalog::CONTEXT_GLOBAL,
            $context->getSalesChannelId(),
            $context->getContext(),
        );

        return array_map(static fn (DataLayerEvent $event): array => $event->jsonSerialize(), $events);
    }

    private function hasPendingEvents(PluginConfig $config, Request $request, string $view): bool
    {
        if (!$config->dataLayerEnabled
            || $request->isXmlHttpRequest()
            || StorefrontRequest::isCacheable($request)
            || str_contains($view, self::ERROR_VIEW_FRAGMENT)
        ) {
            return false;
        }

        return $this->pendingEventStore->hasPending();
    }

    private function cspNonce(Request $request): string
    {
        $nonce = $request->attributes->get('csp_nonce');

        return \is_string($nonce) && preg_match(self::NONCE_PATTERN, $nonce) === 1 ? $nonce : '';
    }
}
