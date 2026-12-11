<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Support;

use Shopware\Core\Checkout\Customer\Aggregate\CustomerGroup\CustomerGroupEntity;
use Shopware\Core\Checkout\Customer\CustomerEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;

trait BuildsContexts
{
    protected function salesChannelContext(?CustomerEntity $customer = null): SalesChannelContext
    {
        $salesChannel = new SalesChannelEntity();
        $salesChannel->setId('sc-1');
        $salesChannel->setName('Mein Shop');
        $salesChannel->setNavigationCategoryId('01900000000000000000000000000002');

        $currency = new CurrencyEntity();
        $currency->setId('01900000000000000000000000000001');
        $currency->setIsoCode('EUR');

        $group = new CustomerGroupEntity();
        $group->setId('group');
        $group->setName('Stammkunde');
        $group->setTranslated(['name' => 'Stammkunde']);

        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getSalesChannel')->willReturn($salesChannel);
        $context->method('getSalesChannelId')->willReturn('sc-1');
        $context->method('getCurrency')->willReturn($currency);
        $context->method('getCurrentCustomerGroup')->willReturn($group);
        $context->method('getCustomer')->willReturn($customer);
        $context->method('getContext')->willReturn(Context::createDefaultContext());

        return $context;
    }
}
