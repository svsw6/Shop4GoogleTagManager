<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service;

use Shopware\Core\System\SalesChannel\SalesChannelContext;

class DataLayerService
{
    public function __construct(
        private readonly ConfigService $configService,
        private readonly EnhancedConversionBuilder $enhancedConversionBuilder,
    ) {
    }

    /**
     * @return array{shop: array<string, ?string>, user: array<string, string>}
     */
    public function buildBaseDataLayer(SalesChannelContext $context, ?string $localeCode = null): array
    {
        return [
            'shop' => [
                'name' => $context->getSalesChannel()->getName(),
                'language' => $localeCode,
                'currency' => $context->getCurrency()->getIsoCode(),
            ],
            'user' => [
                'loginStatus' => $context->getCustomer() !== null ? 'logged-in' : 'guest',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildUserData(SalesChannelContext $context): array
    {
        $customer = $context->getCustomer();
        if ($customer === null) {
            return [];
        }

        $config = $this->configService->getConfig($context->getSalesChannelId());
        $data = [];

        if ($config->customerTracking) {
            $group = $context->getCurrentCustomerGroup();
            $data['customerGroup'] = $group->getTranslation('name') ?? $group->getName();
            $data['isGuest'] = $customer->getGuest();
        }

        if ($config->userIdTracking) {
            $data['userId'] = $customer->getId();
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildEnhancedConversionData(SalesChannelContext $context): array
    {
        $customer = $context->getCustomer();
        if ($customer === null) {
            return [];
        }

        return $this->enhancedConversionBuilder->fromCustomer(
            $customer,
            $this->configService->getConfig($context->getSalesChannelId()),
        );
    }
}
