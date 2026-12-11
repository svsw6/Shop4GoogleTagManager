<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\Ecommerce;

use Shopware\Core\Content\Category\CategoryEntity;

final class CategoryPath
{
    public const MAX_LEVELS = 5;

    /**
     * @return list<string>
     */
    public static function fromCategory(?CategoryEntity $category, ?string $rootCategoryId): array
    {
        if ($category === null) {
            return [];
        }

        $breadcrumb = $category->getPlainBreadcrumb();
        if ($breadcrumb === []) {
            return self::limit([$category->getTranslation('name') ?? $category->getName()]);
        }

        if ($rootCategoryId !== null && \array_key_exists($rootCategoryId, $breadcrumb)) {
            $position = (int) array_search($rootCategoryId, array_keys($breadcrumb), true);
            $breadcrumb = \array_slice($breadcrumb, $position + 1, null, true);
        }

        return self::limit($breadcrumb);
    }

    /**
     * @param list<string> $path
     *
     * @return array<string, string>
     */
    public static function toItemFields(array $path): array
    {
        $fields = [];
        foreach (array_values($path) as $level => $name) {
            $fields[$level === 0 ? 'item_category' : 'item_category' . ($level + 1)] = $name;
        }

        return $fields;
    }

    /**
     * @param array<array-key, mixed> $names
     *
     * @return list<string>
     */
    private static function limit(array $names): array
    {
        $valid = array_filter($names, static fn (mixed $name): bool => \is_string($name) && $name !== '');

        return \array_slice(array_values($valid), 0, self::MAX_LEVELS);
    }
}
