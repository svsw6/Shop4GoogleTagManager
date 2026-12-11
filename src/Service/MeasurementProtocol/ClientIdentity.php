<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\MeasurementProtocol;

final class ClientIdentity
{
    public function __construct(
        public readonly string $clientId,
        public readonly ?string $sessionId = null,
        public readonly bool $adUserDataGranted = false,
    ) {
    }
}
