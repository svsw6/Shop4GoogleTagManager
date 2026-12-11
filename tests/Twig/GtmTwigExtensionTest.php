<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\Ecommerce\ItemFactory;
use Shop4GoogleTagManager\Tests\Support\BuildsContexts;
use Shop4GoogleTagManager\Tests\Support\BuildsLineItemMapper;
use Shop4GoogleTagManager\Tests\Support\LineItemFixtures;
use Shop4GoogleTagManager\Twig\GtmTwigExtension;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;

class GtmTwigExtensionTest extends TestCase
{
    use BuildsContexts;
    use BuildsLineItemMapper;

    public function testRenderItemJsonReturnsEmptyObjectForNullProduct(): void
    {
        static::assertSame('{}', $this->extension()->renderItemJson(null));
    }

    public function testRegistersItemAndLineItemFunctions(): void
    {
        $names = array_map(
            static fn ($function): string => $function->getName(),
            $this->extension()->getFunctions(),
        );

        static::assertContains('s4gtm_item_json', $names);
        static::assertContains('s4gtm_line_item_json', $names);
        static::assertNotContains('s4gtm_consume_pending_events', $names);
    }

    public function testLineItemJsonEncodesTheMappedItemWithEscapedMarkup(): void
    {
        $lineItem = LineItemFixtures::cartItem('p1', payload: ['productNumber' => 'SW-1']);
        $lineItem->setLabel('Tom & <Jerry>');

        $json = $this->extension()->renderLineItemJson($lineItem, $this->salesChannelContext());

        static::assertIsString($json);
        static::assertStringNotContainsString('<', $json);
        static::assertSame('Tom & <Jerry>', json_decode($json, true)['item_name']);
        static::assertSame('SW-1', json_decode($json, true)['item_id']);
    }

    public function testLineItemJsonIsNullForUnsupportedInput(): void
    {
        $extension = $this->extension();

        static::assertNull($extension->renderLineItemJson('nope', $this->salesChannelContext()));
        static::assertNull($extension->renderLineItemJson(LineItemFixtures::cartItem('p1'), null));
        static::assertNull($extension->renderLineItemJson(new LineItem('x', 'product'), $this->salesChannelContext()));
    }

    private function extension(): GtmTwigExtension
    {
        return new GtmTwigExtension(new ItemFactory(), $this->lineItemMapper());
    }
}
