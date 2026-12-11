<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\Ecommerce;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\Ecommerce\CategoryPath;
use Shopware\Core\Content\Category\CategoryEntity;

class CategoryPathTest extends TestCase
{
    private const ROOT_ID = 'root';

    public function testNullCategoryYieldsEmptyPath(): void
    {
        static::assertSame([], CategoryPath::fromCategory(null, self::ROOT_ID));
    }

    public function testSalesChannelRootIsCutOffFromTheBreadcrumb(): void
    {
        $category = $this->category([self::ROOT_ID => 'Katalog', 'a' => 'Lebensmittel', 'b' => 'Brot']);

        static::assertSame(['Lebensmittel', 'Brot'], CategoryPath::fromCategory($category, self::ROOT_ID));
    }

    public function testBreadcrumbIsKeptWhenRootIsUnknownOrNotPartOfIt(): void
    {
        $category = $this->category([self::ROOT_ID => 'Katalog', 'a' => 'Lebensmittel']);

        static::assertSame(['Katalog', 'Lebensmittel'], CategoryPath::fromCategory($category, null));
        static::assertSame(['Katalog', 'Lebensmittel'], CategoryPath::fromCategory($category, 'other-root'));
    }

    public function testPathIsLimitedToFiveLevelsAndSkipsEmptyNames(): void
    {
        $category = $this->category(['a' => 'Eins', 'b' => '', 'c' => 'Zwei', 'd' => 'Drei', 'e' => 'Vier', 'f' => 'Fuenf', 'g' => 'Sechs']);

        static::assertSame(
            ['Eins', 'Zwei', 'Drei', 'Vier', 'Fuenf'],
            CategoryPath::fromCategory($category, null),
        );
    }

    public function testCategoryNameIsUsedWhenThereIsNoBreadcrumb(): void
    {
        $category = new CategoryEntity();
        $category->setId('solo');
        $category->setName('Einzelkategorie');

        static::assertSame(['Einzelkategorie'], CategoryPath::fromCategory($category, self::ROOT_ID));
    }

    public function testItemFieldsUseUnnumberedKeyForFirstLevel(): void
    {
        static::assertSame(
            ['item_category' => 'A', 'item_category2' => 'B', 'item_category3' => 'C'],
            CategoryPath::toItemFields(['A', 'B', 'C']),
        );
        static::assertSame([], CategoryPath::toItemFields([]));
    }

    /**
     * @param array<string, string> $breadcrumb
     */
    private function category(array $breadcrumb): CategoryEntity
    {
        $category = new CategoryEntity();
        $category->setId((string) array_key_last($breadcrumb));
        $category->setName((string) end($breadcrumb));
        $category->setTranslated(['breadcrumb' => $breadcrumb]);

        return $category;
    }
}
