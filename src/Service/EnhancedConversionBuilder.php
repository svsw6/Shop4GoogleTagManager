<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service;

use Shop4GoogleTagManager\Struct\PluginConfig;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\System\Country\Aggregate\CountryState\CountryStateEntity;
use Shopware\Core\System\Country\CountryEntity;

class EnhancedConversionBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function fromCustomer(CustomerEntity $customer, PluginConfig $config): array
    {
        $address = $customer->getDefaultBillingAddress();

        return $this->build($config, [
            'email' => $customer->getEmail(),
            'phone' => $address?->getPhoneNumber(),
            'firstName' => $customer->getFirstName(),
            'lastName' => $customer->getLastName(),
            'street' => $address?->getStreet(),
            'zipcode' => $address?->getZipcode(),
            'city' => $address?->getCity(),
            'state' => $address?->getCountryState(),
            'country' => $address?->getCountry(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function fromOrder(OrderEntity $order, PluginConfig $config): array
    {
        $customer = $order->getOrderCustomer();
        $address = $order->getBillingAddress();

        return $this->build($config, [
            'email' => $customer?->getEmail(),
            'phone' => $address?->getPhoneNumber(),
            'firstName' => $address?->getFirstName() ?? $customer?->getFirstName(),
            'lastName' => $address?->getLastName() ?? $customer?->getLastName(),
            'street' => $address?->getStreet(),
            'zipcode' => $address?->getZipcode(),
            'city' => $address?->getCity(),
            'state' => $address?->getCountryState(),
            'country' => $address?->getCountry(),
        ]);
    }

    /**
     * @param array{email: ?string, phone: ?string, firstName: ?string, lastName: ?string, street: ?string, zipcode: ?string, city: ?string, state: ?CountryStateEntity, country: ?CountryEntity} $person
     *
     * @return array<string, mixed>
     */
    private function build(PluginConfig $config, array $person): array
    {
        $email = $this->hash($person['email']);
        if (!$config->enhancedConversionsEnabled() || $email === null) {
            return [];
        }

        $data = ['sha256_email_address' => $email];
        if (!$config->enhancedConversionsFull()) {
            return $data;
        }

        $phone = $this->hash($this->normalizePhone($person['phone']));
        if ($phone !== null) {
            $data['sha256_phone_number'] = $phone;
        }

        $address = array_filter([
            'sha256_first_name' => $this->hash($person['firstName']),
            'sha256_last_name' => $this->hash($person['lastName']),
            'sha256_street' => $this->hash($person['street']),
            'postal_code' => $this->clean($person['zipcode']),
            'city' => $this->clean($person['city']),
            'region' => $this->clean($person['state']?->getName()),
            'country' => $this->clean($person['country']?->getIso()),
        ], static fn (?string $value): bool => $value !== null);

        if ($address !== []) {
            $data['address'] = $address;
        }

        return $data;
    }

    private function hash(?string $value): ?string
    {
        $normalized = mb_strtolower(trim($value ?? ''));

        return $normalized === '' ? null : hash('sha256', $normalized);
    }

    private function normalizePhone(?string $phone): ?string
    {
        $cleaned = preg_replace('/(?!^\+)\D/', '', trim($phone ?? ''));

        return is_string($cleaned) && $cleaned !== '' ? $cleaned : null;
    }

    private function clean(?string $value): ?string
    {
        $trimmed = trim($value ?? '');

        return $trimmed === '' ? null : $trimmed;
    }
}
