<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

class Migration1798454369MergeEventSwitches extends MigrationStep
{
    private const PREFIX = 'Shop4GoogleTagManager.config.';

    private const MERGED_SWITCHES = [
        'enhancedEcommerce' => ['std.view_item', 'std.view_item_list', 'std.search'],
        'checkoutTracking' => ['std.view_cart', 'std.begin_checkout', 'std.add_shipping_info', 'std.add_payment_info', 'std.purchase'],
        'std.newsletter_signup' => ['trackNewsletter'],
    ];

    public function getCreationTimestamp(): int
    {
        return 1798454369;
    }

    public function update(Connection $connection): void
    {
        $switches = $this->loadSwitches($connection);

        foreach (self::MERGED_SWITCHES as $removed => $targets) {
            foreach ($targets as $target) {
                foreach (array_keys($switches) as $scope) {
                    if (isset($switches[$scope][$removed]) || isset($switches[$scope][$target])) {
                        $enabled = $this->isEnabled($switches, $scope, $removed) && $this->isEnabled($switches, $scope, $target);
                        $this->save($connection, $scope, $target, $enabled);
                    }
                }
            }

            $connection->executeStatement(
                'DELETE FROM `system_config` WHERE `configuration_key` = :key',
                ['key' => self::PREFIX . $removed],
            );
        }
    }

    private function loadSwitches(Connection $connection): array
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT `configuration_key`, `configuration_value`, LOWER(HEX(`sales_channel_id`)) AS `sales_channel_id`
             FROM `system_config`
             WHERE `configuration_key` LIKE :prefix',
            ['prefix' => self::PREFIX . '%'],
        );

        $switches = [];
        foreach ($rows as $row) {
            $value = json_decode((string) $row['configuration_value'], true)['_value'] ?? null;
            if (\is_scalar($value)) {
                $switches[$row['sales_channel_id'] ?? ''][substr($row['configuration_key'], \strlen(self::PREFIX))] = (bool) $value;
            }
        }

        return $switches;
    }

    private function isEnabled(array $switches, string $scope, string $key): bool
    {
        return $switches[$scope][$key] ?? $switches[''][$key] ?? true;
    }

    private function save(Connection $connection, string $scope, string $key, bool $enabled): void
    {
        $salesChannelId = $scope === '' ? null : Uuid::fromHexToBytes($scope);
        $value = json_encode(['_value' => $enabled], \JSON_THROW_ON_ERROR);
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $id = $connection->fetchOne(
            'SELECT `id` FROM `system_config` WHERE `configuration_key` = :key AND `sales_channel_id` <=> :salesChannelId',
            ['key' => self::PREFIX . $key, 'salesChannelId' => $salesChannelId],
        );

        if ($id !== false) {
            $connection->update('system_config', ['configuration_value' => $value, 'updated_at' => $now], ['id' => $id]);

            return;
        }

        $connection->insert('system_config', [
            'id' => Uuid::randomBytes(),
            'configuration_key' => self::PREFIX . $key,
            'configuration_value' => $value,
            'sales_channel_id' => $salesChannelId,
            'created_at' => $now,
        ]);
    }
}
