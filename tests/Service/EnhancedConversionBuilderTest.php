<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\EnhancedConversionBuilder;
use Shop4GoogleTagManager\Tests\Support\PluginConfigFactory;
use Shopware\Core\Checkout\Customer\Aggregate\CustomerAddress\CustomerAddressEntity;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderAddress\OrderAddressEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderCustomer\OrderCustomerEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\System\Country\Aggregate\CountryState\CountryStateEntity;
use Shopware\Core\System\Country\CountryEntity;

class EnhancedConversionBuilderTest extends TestCase
{
    public function testCustomerYieldsNothingWhenEnhancedConversionsAreOff(): void
    {
        $config = PluginConfigFactory::create(['enhancedConversions' => 'off']);

        static::assertSame([], (new EnhancedConversionBuilder())->fromCustomer($this->customer(), $config));
    }

    public function testCustomerEmailModeHashesOnlyTheNormalizedEmail(): void
    {
        $config = PluginConfigFactory::create(['enhancedConversions' => 'email']);

        $data = (new EnhancedConversionBuilder())->fromCustomer($this->customer(), $config);

        static::assertSame(['sha256_email_address' => hash('sha256', 'max@example.com')], $data);
    }

    public function testCustomerFullModeAddsHashedPhoneNameStreetAndPlainRegionFields(): void
    {
        $config = PluginConfigFactory::create(['enhancedConversions' => 'full']);

        $data = (new EnhancedConversionBuilder())->fromCustomer($this->customer(), $config);

        static::assertSame(hash('sha256', 'max@example.com'), $data['sha256_email_address']);
        static::assertSame(hash('sha256', '+4915112345678'), $data['sha256_phone_number']);
        static::assertSame(hash('sha256', 'max'), $data['address']['sha256_first_name']);
        static::assertSame(hash('sha256', 'mustermann'), $data['address']['sha256_last_name']);
        static::assertSame(hash('sha256', 'musterstrasse 1'), $data['address']['sha256_street']);
        static::assertSame('10115', $data['address']['postal_code']);
        static::assertSame('Berlin', $data['address']['city']);
        static::assertSame('Berlin', $data['address']['region']);
        static::assertSame('DE', $data['address']['country']);
    }

    public function testCustomerWithoutEmailYieldsNothingEvenInFullMode(): void
    {
        $customer = $this->customer();
        $customer->setEmail('   ');

        $config = PluginConfigFactory::create(['enhancedConversions' => 'full']);

        static::assertSame([], (new EnhancedConversionBuilder())->fromCustomer($customer, $config));
    }

    public function testCustomerFullModeOmitsMissingAddressParts(): void
    {
        $customer = $this->customer();
        $address = new CustomerAddressEntity();
        $address->setId('addr');
        $address->setStreet('Musterstrasse 1');
        $address->setCity('   ');
        $customer->setDefaultBillingAddress($address);

        $config = PluginConfigFactory::create(['enhancedConversions' => 'full']);

        $data = (new EnhancedConversionBuilder())->fromCustomer($customer, $config);

        static::assertArrayNotHasKey('sha256_phone_number', $data);
        static::assertSame(hash('sha256', 'max'), $data['address']['sha256_first_name']);
        static::assertSame(hash('sha256', 'musterstrasse 1'), $data['address']['sha256_street']);
        static::assertArrayNotHasKey('city', $data['address']);
        static::assertArrayNotHasKey('postal_code', $data['address']);
    }

    public function testOrderYieldsNothingWhenEnhancedConversionsAreOff(): void
    {
        $config = PluginConfigFactory::create(['enhancedConversions' => 'off']);

        static::assertSame([], (new EnhancedConversionBuilder())->fromOrder($this->order(), $config));
    }

    public function testOrderEmailModeHashesOnlyTheOrderCustomerEmail(): void
    {
        $config = PluginConfigFactory::create(['enhancedConversions' => 'email']);

        $data = (new EnhancedConversionBuilder())->fromOrder($this->order(), $config);

        static::assertSame(['sha256_email_address' => hash('sha256', 'gast@example.com')], $data);
    }

    public function testOrderFullModeReadsNameAndAddressFromTheBillingAddress(): void
    {
        $config = PluginConfigFactory::create(['enhancedConversions' => 'full']);

        $data = (new EnhancedConversionBuilder())->fromOrder($this->order(), $config);

        static::assertSame(hash('sha256', 'gast@example.com'), $data['sha256_email_address']);
        static::assertSame(hash('sha256', '0301234567'), $data['sha256_phone_number']);
        static::assertSame(hash('sha256', 'erika'), $data['address']['sha256_first_name']);
        static::assertSame(hash('sha256', 'beispiel'), $data['address']['sha256_last_name']);
        static::assertSame('20095', $data['address']['postal_code']);
        static::assertSame('AT', $data['address']['country']);
    }

    public function testOrderWithoutCustomerYieldsNothing(): void
    {
        $config = PluginConfigFactory::create(['enhancedConversions' => 'email']);

        static::assertSame([], (new EnhancedConversionBuilder())->fromOrder(new OrderEntity(), $config));
    }

    private function customer(): CustomerEntity
    {
        $country = new CountryEntity();
        $country->setId('de');
        $country->setIso('DE');

        $state = new CountryStateEntity();
        $state->setId('be');
        $state->setName('Berlin');

        $address = new CustomerAddressEntity();
        $address->setId('addr');
        $address->setPhoneNumber(' +49 151 12345678 ');
        $address->setStreet('Musterstrasse 1');
        $address->setZipcode('10115');
        $address->setCity('Berlin');
        $address->setCountry($country);
        $address->setCountryState($state);

        $customer = new CustomerEntity();
        $customer->setId('cust');
        $customer->setEmail('Max@Example.com');
        $customer->setFirstName('Max');
        $customer->setLastName('Mustermann');
        $customer->setDefaultBillingAddress($address);

        return $customer;
    }

    private function order(): OrderEntity
    {
        $country = new CountryEntity();
        $country->setId('at');
        $country->setIso('AT');

        $address = new OrderAddressEntity();
        $address->setId('addr');
        $address->setFirstName('Erika');
        $address->setLastName('Beispiel');
        $address->setStreet('Hafenstrasse 2');
        $address->setZipcode('20095');
        $address->setCity('Hamburg');
        $address->setPhoneNumber('030 1234567');
        $address->setCountry($country);

        $customer = new OrderCustomerEntity();
        $customer->setId('oc');
        $customer->setEmail('Gast@Example.com');
        $customer->setFirstName('Ignored');
        $customer->setLastName('Ignored');

        $order = new OrderEntity();
        $order->setId('order');
        $order->setOrderCustomer($customer);
        $order->setBillingAddress($address);

        return $order;
    }
}
