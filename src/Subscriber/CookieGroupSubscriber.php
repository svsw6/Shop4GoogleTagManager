<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Subscriber;

use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Struct\PluginConfig;
use Shopware\Core\Content\Cookie\Event\CookieGroupCollectEvent;
use Shopware\Core\Content\Cookie\Service\CookieProvider;
use Shopware\Core\Content\Cookie\Struct\CookieEntry;
use Shopware\Core\Content\Cookie\Struct\CookieEntryCollection;
use Shopware\Core\Content\Cookie\Struct\CookieGroup;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class CookieGroupSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ConfigService $configService,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CookieGroupCollectEvent::class => 'onCollect',
        ];
    }

    public function onCollect(CookieGroupCollectEvent $event): void
    {
        $config = $this->configService->getConfig($event->getSalesChannelContext()->getSalesChannelId());
        if (!$config->isOperational()) {
            return;
        }

        foreach ($event->cookieGroupCollection as $group) {
            foreach ($this->entriesFor($group->getTechnicalName(), $config) as $entry) {
                $this->addEntry($group, $entry);
            }
        }
    }

    /**
     * @return list<CookieEntry>
     */
    private function entriesFor(string $groupName, PluginConfig $config): array
    {
        if ($groupName === CookieProvider::SNIPPET_NAME_COOKIE_GROUP_STATISTICAL) {
            return [$this->entry(ConsentService::COOKIE_ANALYTICS, 'analytics', $config)];
        }

        if ($groupName === CookieProvider::SNIPPET_NAME_COOKIE_GROUP_MARKETING && $config->usesMarketingConsent()) {
            $snippet = $config->enhancedConversionsEnabled() ? 'marketingEnhanced' : 'marketing';

            return [$this->entry(ConsentService::COOKIE_MARKETING, $snippet, $config)];
        }

        return [];
    }

    private function entry(string $cookie, string $snippet, PluginConfig $config): CookieEntry
    {
        $entry = new CookieEntry($cookie);
        $entry->name = 'shop4Gtm.cookie.' . $snippet . '.name';
        $entry->description = 'shop4Gtm.cookie.' . $snippet . '.description';
        $entry->value = ConsentService::GRANTED_VALUE;
        $entry->expiration = $config->consentCookieLifetime;

        return $entry;
    }

    private function addEntry(CookieGroup $group, CookieEntry $entry): void
    {
        $entries = $group->getEntries() ?? new CookieEntryCollection();
        $entries->add($entry);
        $group->setEntries($entries);
    }
}
