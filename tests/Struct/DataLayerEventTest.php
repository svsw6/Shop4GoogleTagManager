<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Struct;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Struct\DataLayerEvent;

class DataLayerEventTest extends TestCase
{
    public function testSerializationPutsEventFirstAndOmitsOnceKeyByDefault(): void
    {
        $event = new DataLayerEvent('login', ['method' => 'shopware']);

        static::assertSame(['event' => 'login', 'method' => 'shopware'], $event->jsonSerialize());
    }

    public function testOnceKeyIsSerializedAsUnderscoreOnce(): void
    {
        $event = new DataLayerEvent('begin_checkout', ['ecommerce' => []], 'begin_checkout:token');

        static::assertSame('begin_checkout:token', $event->jsonSerialize()['_once']);
        static::assertSame('begin_checkout:token', $event->jsonSerialize()[DataLayerEvent::ONCE_KEY]);
    }

    public function testReservedKeysInDataCannotOverrideEventOrOnceKey(): void
    {
        $event = new DataLayerEvent('purchase', ['event' => 'hijacked', '_once' => 'forged'], 'real');

        $serialized = $event->jsonSerialize();

        static::assertSame('purchase', $serialized['event']);
        static::assertSame('real', $serialized['_once']);
    }

    public function testForgedOnceKeyIsDroppedWhenEventHasNone(): void
    {
        $event = new DataLayerEvent('purchase', ['_once' => 'forged']);

        static::assertArrayNotHasKey('_once', $event->jsonSerialize());
    }

    public function testWithReplacesEventAndDataButKeepsTheOnceKey(): void
    {
        $event = (new DataLayerEvent('begin_checkout', ['a' => 1], 'key'))->with('custom_checkout', ['b' => 2]);

        static::assertSame(['event' => 'custom_checkout', 'b' => 2, '_once' => 'key'], $event->jsonSerialize());
    }
}
