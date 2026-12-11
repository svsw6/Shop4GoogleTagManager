<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\DataLayerService;
use Shop4GoogleTagManager\Service\EnhancedConversionBuilder;
use Shop4GoogleTagManager\Tests\Support\BuildsConfigService;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shopware\Core\Checkout\Customer\CustomerEntity;

class DataLayerServiceTest extends TestCase
{
    use BuildsConfigService;
    use BuildsContexts;

    public function testBaseDataLayerContainsNoIdentifyingData(): void
    {
        $service = $this->service(['customerTracking' => true, 'userIdTracking' => true]);

        $data = $service->buildBaseDataLayer($this->salesChannelContext($this->customer('cust-1', false)), 'de-DE');

        static::assertSame('Mein Shop', $data['shop']['name']);
        static::assertArrayNotHasKey('salesChannelId', $data['shop']);
        static::assertSame('de-DE', $data['shop']['language']);
        static::assertSame('EUR', $data['shop']['currency']);
        static::assertSame(['loginStatus' => 'logged-in'], $data['user']);
    }

    public function testBaseDataLayerReportsGuestWithoutCustomer(): void
    {
        $data = $this->service()->buildBaseDataLayer($this->salesChannelContext(null));

        static::assertSame('guest', $data['user']['loginStatus']);
    }

    public function testUserDataIsEmptyWithoutCustomer(): void
    {
        $service = $this->service(['customerTracking' => true, 'userIdTracking' => true]);

        static::assertSame([], $service->buildUserData($this->salesChannelContext(null)));
    }

    public function testCustomerTrackingSendsOnlyNonIdentifyingFields(): void
    {
        $service = $this->service(['customerTracking' => true, 'userIdTracking' => false]);

        $data = $service->buildUserData($this->salesChannelContext($this->customer('cust-1', false)));

        static::assertSame(['customerGroup' => 'Stammkunde', 'isGuest' => false], $data);
    }

    public function testUserIdIsSentOnlyWhenUserIdTrackingIsEnabled(): void
    {
        $service = $this->service(['customerTracking' => false, 'userIdTracking' => true]);

        $data = $service->buildUserData($this->salesChannelContext($this->customer('cust-1', true)));

        static::assertSame(['userId' => 'cust-1'], $data);
    }

    public function testUserIdAndGroupCombineWhenBothAreEnabled(): void
    {
        $service = $this->service(['customerTracking' => true, 'userIdTracking' => true]);

        $data = $service->buildUserData($this->salesChannelContext($this->customer('cust-1', false)));

        static::assertSame('cust-1', $data['userId']);
        static::assertSame('Stammkunde', $data['customerGroup']);
    }

    public function testUserDataIsEmptyWhenAllTrackingIsDisabled(): void
    {
        $service = $this->service(['customerTracking' => false, 'userIdTracking' => false]);

        static::assertSame([], $service->buildUserData($this->salesChannelContext($this->customer('cust-1', false))));
    }

    public function testEnhancedConversionDataIsEmptyWhenDisabled(): void
    {
        $service = $this->service(['enhancedConversions' => 'off']);

        static::assertSame([], $service->buildEnhancedConversionData($this->salesChannelContext($this->customer('cust-1', false))));
    }

    public function testEnhancedConversionDataIsEmptyWithoutCustomer(): void
    {
        $service = $this->service(['enhancedConversions' => 'email']);

        static::assertSame([], $service->buildEnhancedConversionData($this->salesChannelContext(null)));
    }

    public function testEnhancedConversionDataDelegatesToTheBuilderWithTheCurrentConfig(): void
    {
        $service = $this->service(['enhancedConversions' => 'email']);

        $data = $service->buildEnhancedConversionData($this->salesChannelContext($this->customer('cust-1', false)));

        static::assertSame(['sha256_email_address' => hash('sha256', 'max@example.com')], $data);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function service(array $config = []): DataLayerService
    {
        return new DataLayerService($this->configService($config), new EnhancedConversionBuilder());
    }

    private function customer(string $id, bool $guest): CustomerEntity
    {
        $customer = new CustomerEntity();
        $customer->setId($id);
        $customer->setGuest($guest);
        $customer->setEmail('Max@Example.com');
        $customer->setFirstName('Max');
        $customer->setLastName('Mustermann');

        return $customer;
    }
}
