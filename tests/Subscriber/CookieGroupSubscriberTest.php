<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Subscriber;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\ConsentService;
use Shop4GoogleTagManager\Subscriber\CookieGroupSubscriber;
use Shop4GoogleTagManager\Tests\Support\BuildsConfigService;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shopware\Core\Content\Cookie\Event\CookieGroupCollectEvent;
use Shopware\Core\Content\Cookie\Service\CookieProvider;
use Shopware\Core\Content\Cookie\Struct\CookieEntry;
use Shopware\Core\Content\Cookie\Struct\CookieEntryCollection;
use Shopware\Core\Content\Cookie\Struct\CookieGroup;
use Shopware\Core\Content\Cookie\Struct\CookieGroupCollection;
use Symfony\Component\HttpFoundation\Request;

class CookieGroupSubscriberTest extends TestCase
{
    use BuildsConfigService;
    use BuildsContexts;

    public function testSubscribesToCookieGroupCollection(): void
    {
        static::assertSame(
            [CookieGroupCollectEvent::class => 'onCollect'],
            CookieGroupSubscriber::getSubscribedEvents(),
        );
    }

    public function testAnalyticsCookieIsAddedToTheStatisticalGroup(): void
    {
        $groups = $this->collect(['consentCookieLifetime' => 90]);

        $entries = $this->entries($groups, CookieProvider::SNIPPET_NAME_COOKIE_GROUP_STATISTICAL);

        static::assertCount(1, $entries);
        static::assertSame(ConsentService::COOKIE_ANALYTICS, $entries[0]->cookie);
        static::assertSame('1', $entries[0]->value);
        static::assertSame(90, $entries[0]->expiration);
        static::assertSame('shop4Gtm.cookie.analytics.name', $entries[0]->name);
    }

    public function testMarketingCookieIsAddedWhenRemarketingIsOn(): void
    {
        $groups = $this->collect(['remarketing' => true]);

        $entries = $this->entries($groups, CookieProvider::SNIPPET_NAME_COOKIE_GROUP_MARKETING);

        static::assertCount(1, $entries);
        static::assertSame(ConsentService::COOKIE_MARKETING, $entries[0]->cookie);
        static::assertSame('shop4Gtm.cookie.marketing.description', $entries[0]->description);
    }

    public function testMarketingCookieUsesTheEnhancedWordingWithEnhancedConversions(): void
    {
        $groups = $this->collect(['remarketing' => false, 'enhancedConversions' => 'email']);

        $entries = $this->entries($groups, CookieProvider::SNIPPET_NAME_COOKIE_GROUP_MARKETING);

        static::assertCount(1, $entries);
        static::assertSame('shop4Gtm.cookie.marketingEnhanced.description', $entries[0]->description);
    }

    public function testMarketingGroupStaysUntouchedWithoutMarketingConsentUse(): void
    {
        $groups = $this->collect(['remarketing' => false, 'enhancedConversions' => 'off']);

        static::assertSame([], $this->entries($groups, CookieProvider::SNIPPET_NAME_COOKIE_GROUP_MARKETING));
    }

    public function testNothingIsAddedWhenThePluginIsNotOperational(): void
    {
        $groups = $this->collect(['active' => false, 'remarketing' => true]);

        static::assertSame([], $this->entries($groups, CookieProvider::SNIPPET_NAME_COOKIE_GROUP_STATISTICAL));
        static::assertSame([], $this->entries($groups, CookieProvider::SNIPPET_NAME_COOKIE_GROUP_MARKETING));
    }

    public function testExistingEntriesAndOtherGroupsAreKept(): void
    {
        $statistical = new CookieGroup(CookieProvider::SNIPPET_NAME_COOKIE_GROUP_STATISTICAL);
        $statistical->setEntries(new CookieEntryCollection([new CookieEntry('foreign')]));
        $comfort = new CookieGroup(CookieProvider::SNIPPET_NAME_COOKIE_GROUP_COMFORT_FEATURES);

        $groups = $this->collect([], new CookieGroupCollection([$statistical, $comfort]));

        $cookies = array_map(
            static fn (CookieEntry $entry): string => $entry->cookie,
            $this->entries($groups, CookieProvider::SNIPPET_NAME_COOKIE_GROUP_STATISTICAL),
        );
        static::assertSame(['foreign', ConsentService::COOKIE_ANALYTICS], array_values($cookies));
        static::assertNull($groups->get(CookieProvider::SNIPPET_NAME_COOKIE_GROUP_COMFORT_FEATURES)?->getEntries());
    }

    /**
     * @param array<string, mixed> $config
     */
    private function collect(array $config, ?CookieGroupCollection $groups = null): CookieGroupCollection
    {
        $groups ??= new CookieGroupCollection([
            new CookieGroup(CookieProvider::SNIPPET_NAME_COOKIE_GROUP_STATISTICAL),
            new CookieGroup(CookieProvider::SNIPPET_NAME_COOKIE_GROUP_MARKETING),
        ]);

        $event = new CookieGroupCollectEvent($groups, new Request(), $this->salesChannelContext());
        (new CookieGroupSubscriber($this->configService($config)))->onCollect($event);

        return $event->cookieGroupCollection;
    }

    /**
     * @return list<CookieEntry>
     */
    private function entries(CookieGroupCollection $groups, string $technicalName): array
    {
        return array_values($groups->get($technicalName)?->getEntries()?->getElements() ?? []);
    }
}
