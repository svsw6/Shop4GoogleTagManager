<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Struct;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Struct\DataLayerEvent;
use Shop4GoogleTagManager\Struct\GtmPageExtension;

class GtmPageExtensionTest extends TestCase
{
    public function testFreshExtensionHasNoContent(): void
    {
        static::assertFalse((new GtmPageExtension())->hasContent());
    }

    public function testEachKindOfContentCountsAsContent(): void
    {
        $withEvent = new GtmPageExtension();
        $withEvent->addEvent(new DataLayerEvent('view_item'));

        $withSubmitEvent = new GtmPageExtension();
        $withSubmitEvent->addOrderSubmitEvent(new DataLayerEvent('add_payment_info'));

        $withConversion = new GtmPageExtension();
        $withConversion->setEnhancedConversion(['sha256_email_address' => 'abc']);

        static::assertTrue($withEvent->hasContent());
        static::assertTrue($withSubmitEvent->hasContent());
        static::assertTrue($withConversion->hasContent());
    }

    public function testPageEventsAndOrderSubmitEventsAreSerializedSeparately(): void
    {
        $extension = new GtmPageExtension();
        $extension->addEvent(new DataLayerEvent('begin_checkout', [], 'once'));
        $extension->addOrderSubmitEvent(new DataLayerEvent('add_shipping_info', ['a' => 1]));

        static::assertSame([['event' => 'begin_checkout', '_once' => 'once']], $extension->getSerializedEvents());
        static::assertSame([['event' => 'add_shipping_info', 'a' => 1]], $extension->getSerializedOrderSubmitEvents());
    }

    public function testEnhancedConversionIsReturnedAsStored(): void
    {
        $extension = new GtmPageExtension();
        $extension->setEnhancedConversion(['sha256_email_address' => 'abc']);

        static::assertSame(['sha256_email_address' => 'abc'], $extension->getEnhancedConversion());
    }
}
