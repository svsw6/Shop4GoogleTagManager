<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Tests\Service\MeasurementProtocol;

use PHPUnit\Framework\TestCase;
use Shop4GoogleTagManager\Service\MeasurementProtocol\ClientIdentity;
use Shop4GoogleTagManager\Service\MeasurementProtocol\OrderTrackingState;

class OrderTrackingStateTest extends TestCase
{
    public function testStateSurvivesACustomFieldRoundTrip(): void
    {
        $state = (new OrderTrackingState())
            ->withIdentity(new ClientIdentity('123.456', '789', true))
            ->withPurchaseTracked()
            ->withRefundSent();

        $restored = OrderTrackingState::fromCustomFields([OrderTrackingState::CUSTOM_FIELD => $state->toCustomField()]);

        static::assertNotNull($restored->identity);
        static::assertSame('123.456', $restored->identity->clientId);
        static::assertSame('789', $restored->identity->sessionId);
        static::assertTrue($restored->identity->adUserDataGranted);
        static::assertTrue($restored->purchaseTracked);
        static::assertTrue($restored->refundSent);
    }

    public function testIdentityWithoutSessionRoundTripsWithNullSession(): void
    {
        $state = (new OrderTrackingState())->withIdentity(new ClientIdentity('123.456'));

        $restored = OrderTrackingState::fromCustomFields([OrderTrackingState::CUSTOM_FIELD => $state->toCustomField()]);

        static::assertNotNull($restored->identity);
        static::assertNull($restored->identity->sessionId);
        static::assertFalse($restored->identity->adUserDataGranted);
        static::assertFalse($restored->purchaseTracked);
    }

    public function testMissingOrMalformedCustomFieldsYieldAnEmptyState(): void
    {
        foreach ([null, [], [OrderTrackingState::CUSTOM_FIELD => 'garbage'], [OrderTrackingState::CUSTOM_FIELD => ['clientId' => '']]] as $customFields) {
            $state = OrderTrackingState::fromCustomFields($customFields);

            static::assertNull($state->identity);
            static::assertFalse($state->purchaseTracked);
            static::assertFalse($state->refundSent);
        }
    }

    public function testFlagsMustBeStrictBooleans(): void
    {
        $state = OrderTrackingState::fromCustomFields([OrderTrackingState::CUSTOM_FIELD => [
            'clientId' => '1.2',
            'purchaseTracked' => 'true',
            'refundSent' => 1,
        ]]);

        static::assertFalse($state->purchaseTracked);
        static::assertFalse($state->refundSent);
    }

    public function testTransitionsKeepTheOtherFieldsAndDoNotMutateTheOriginal(): void
    {
        $identity = new ClientIdentity('1.2');
        $original = (new OrderTrackingState())->withIdentity($identity);

        $tracked = $original->withPurchaseTracked();

        static::assertSame($identity, $tracked->identity);
        static::assertTrue($tracked->purchaseTracked);
        static::assertFalse($tracked->refundSent);
        static::assertFalse($original->purchaseTracked);
    }
}
