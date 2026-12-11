<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Support;

use Shop4GoogleTagManager\Struct\PluginConfig;

final class PluginConfigFactory
{
    private const DEFAULTS = [
        'active' => true,
        'containerId' => 'GTM-ABC123',
        'debug' => false,
        'dataLayerEnabled' => true,
        'enhancedEcommerce' => true,
        'checkoutTracking' => true,
        'remarketing' => false,
        'userIdTracking' => false,
        'customerTracking' => true,
        'trackContactForm' => false,
        'trackNewsletter' => true,
        'trackCustomForms' => false,
    ];

    /**
     * @param array<string, mixed> $overrides
     */
    public static function create(array $overrides = []): PluginConfig
    {
        return new PluginConfig(...[...self::DEFAULTS, ...$overrides]);
    }
}
