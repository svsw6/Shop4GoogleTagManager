<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Support;

use Shop4GoogleTagManager\Service\ConfigService;
use Shop4GoogleTagManager\Struct\PluginConfig;

final class PluginConfigFactory
{
    public static function create(array $overrides = []): PluginConfig
    {
        return new PluginConfig(...[
            ...ConfigService::DEFAULTS,
            ...ConfigService::INT_DEFAULTS,
            ...array_map(static fn (array $field): string => $field[1], ConfigService::ENUM_DEFAULTS),
            ...array_fill_keys(array_keys(ConfigService::PATTERN_FIELDS), ''),
            'containerId' => 'GTM-ABC123',
            'remarketing' => false,
            ...$overrides,
        ]);
    }
}
