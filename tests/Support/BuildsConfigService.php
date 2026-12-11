<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Support;

use Shop4GoogleTagManager\Service\ConfigService;

trait BuildsConfigService
{
    /**
     * @param array<string, mixed> $overrides
     */
    protected function configService(array $overrides = [], bool $standardEventsEnabled = true): ConfigService
    {
        $configService = $this->createMock(ConfigService::class);
        $configService->method('getConfig')->willReturn(PluginConfigFactory::create($overrides));
        $configService->method('isStandardEventEnabled')->willReturn($standardEventsEnabled);
        $configService->method('getClientEventConfig')->willReturn([]);
        $configService->method('getStandardEventOverride')->willReturn(['ga4Event' => '', 'payload' => []]);

        return $configService;
    }
}
