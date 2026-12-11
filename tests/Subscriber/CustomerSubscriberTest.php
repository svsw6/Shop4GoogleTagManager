<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Subscriber;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shop4GoogleTagManager\Service\PendingEventStore;
use Shop4GoogleTagManager\Service\StandardEventDecorator;
use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shop4GoogleTagManager\Subscriber\CustomerSubscriber;
use Shop4GoogleTagManager\Tests\Support\BuildsConfigService;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Customer\Event\CustomerLoginEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerLogoutEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerRegisterEvent;
use Shopware\Core\Content\Newsletter\Aggregate\NewsletterRecipient\NewsletterRecipientEntity;
use Shopware\Core\Content\Newsletter\Event\NewsletterConfirmEvent;
use Shopware\Core\Content\Newsletter\SalesChannel\NewsletterSubscribeRoute;
use Shopware\Core\Framework\Context;

class CustomerSubscriberTest extends TestCase
{
    use BuildsConfigService;
    use BuildsContexts;

    public function testLoginQueuesLoginEventWithShopwareMethod(): void
    {
        $queued = $this->dispatch(static function (CustomerSubscriber $subscriber, self $test): void {
            $subscriber->onLogin(new CustomerLoginEvent($test->salesChannelContext(), $test->customer(false), 'token'));
        });

        static::assertSame([['event' => 'login', 'method' => 'shopware']], $queued);
    }

    public function testRegistrationQueuesSignUpEvent(): void
    {
        $queued = $this->dispatch(static function (CustomerSubscriber $subscriber, self $test): void {
            $subscriber->onRegister(new CustomerRegisterEvent($test->salesChannelContext(), $test->customer(false)));
        });

        static::assertSame([['event' => 'sign_up', 'method' => 'shopware']], $queued);
    }

    public function testLogoutOfRegisteredCustomerQueuesLogoutEvent(): void
    {
        $queued = $this->dispatch(static function (CustomerSubscriber $subscriber, self $test): void {
            $subscriber->onLogout(new CustomerLogoutEvent($test->salesChannelContext(), $test->customer(false)));
        });

        static::assertSame([['event' => 'logout']], $queued);
    }

    public function testGuestCheckoutIsNeitherLoginNorSignUp(): void
    {
        $queued = $this->dispatch(static function (CustomerSubscriber $subscriber, self $test): void {
            $subscriber->onRegister(new CustomerRegisterEvent($test->salesChannelContext(), $test->customer(true)));
            $subscriber->onLogin(new CustomerLoginEvent($test->salesChannelContext(), $test->customer(true), 'token'));
        });

        static::assertSame([], $queued);
    }

    public function testLogoutOfGuestIsSkipped(): void
    {
        $queued = $this->dispatch(static function (CustomerSubscriber $subscriber, self $test): void {
            $subscriber->onLogout(new CustomerLogoutEvent($test->salesChannelContext(), $test->customer(true)));
        });

        static::assertSame([], $queued);
    }

    public function testNewsletterWithDirectStatusUsesDirectMethod(): void
    {
        $queued = $this->dispatch(static function (CustomerSubscriber $subscriber, self $test): void {
            $subscriber->onNewsletterConfirm($test->newsletterEvent(NewsletterSubscribeRoute::STATUS_DIRECT));
        });

        static::assertSame([['event' => 'newsletter_signup', 'method' => 'direct']], $queued);
    }

    public function testNewsletterConfirmedViaOptInUsesDoubleOptInMethod(): void
    {
        $queued = $this->dispatch(static function (CustomerSubscriber $subscriber, self $test): void {
            $subscriber->onNewsletterConfirm($test->newsletterEvent(NewsletterSubscribeRoute::STATUS_OPT_IN));
        });

        static::assertSame([['event' => 'newsletter_signup', 'method' => 'double-opt-in']], $queued);
    }

    public function testNewsletterIsSkippedWhenNewsletterTrackingIsOff(): void
    {
        $queued = $this->dispatch(static function (CustomerSubscriber $subscriber, self $test): void {
            $subscriber->onNewsletterConfirm($test->newsletterEvent(NewsletterSubscribeRoute::STATUS_DIRECT));
        }, ['trackNewsletter' => false]);

        static::assertSame([], $queued);
    }

    public function testNothingIsQueuedWhenEventTrackingIsOff(): void
    {
        $queued = $this->dispatch(static function (CustomerSubscriber $subscriber, self $test): void {
            $subscriber->onLogin(new CustomerLoginEvent($test->salesChannelContext(), $test->customer(false), 'token'));
        }, ['dataLayerEnabled' => false]);

        static::assertSame([], $queued);
    }

    public function testNothingIsQueuedWhenTheStandardEventIsDisabled(): void
    {
        $queued = $this->dispatch(static function (CustomerSubscriber $subscriber, self $test): void {
            $subscriber->onLogin(new CustomerLoginEvent($test->salesChannelContext(), $test->customer(false), 'token'));
        }, standardEventsEnabled: false);

        static::assertSame([], $queued);
    }

    public function testQueueFailuresAreSwallowed(): void
    {
        $store = $this->createMock(PendingEventStore::class);
        $store->method('add')->willThrowException(new \RuntimeException('session gone'));
        $configService = $this->configService();
        $subscriber = new CustomerSubscriber($configService, $store, new StandardEventDecorator($configService), new NullLogger());

        $subscriber->onLogin(new CustomerLoginEvent($this->salesChannelContext(), $this->customer(false), 'token'));

        $this->addToAssertionCount(1);
    }

    /**
     * @param array<string, mixed> $config
     * @return list<array<string, mixed>>
     */
    private function dispatch(callable $trigger, array $config = [], bool $standardEventsEnabled = true): array
    {
        $queued = [];
        $store = $this->createMock(PendingEventStore::class);
        $store->method('add')->willReturnCallback(static function (DataLayerEvent $event) use (&$queued): void {
            $queued[] = $event->jsonSerialize();
        });

        $configService = $this->configService($config, $standardEventsEnabled);
        $trigger(new CustomerSubscriber($configService, $store, new StandardEventDecorator($configService), new NullLogger()), $this);

        return $queued;
    }

    private function customer(bool $guest): CustomerEntity
    {
        $customer = new CustomerEntity();
        $customer->setId('cust-1');
        $customer->setGuest($guest);

        return $customer;
    }

    private function newsletterEvent(string $status): NewsletterConfirmEvent
    {
        $recipient = new NewsletterRecipientEntity();
        $recipient->setId('recipient');
        $recipient->setStatus($status);

        return new NewsletterConfirmEvent(Context::createDefaultContext(), $recipient, 'sc-1');
    }
}
