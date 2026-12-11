<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Service\MeasurementProtocol;

final class OrderTrackingState
{
    public const CUSTOM_FIELD = 's4gtm_tracking';

    public function __construct(
        public readonly ?ClientIdentity $identity = null,
        public readonly bool $purchaseTracked = false,
        public readonly bool $refundSent = false,
    ) {
    }

    /**
     * @param array<string, mixed>|null $customFields
     */
    public static function fromCustomFields(?array $customFields): self
    {
        $data = $customFields[self::CUSTOM_FIELD] ?? [];
        if (!\is_array($data)) {
            return new self();
        }

        $clientId = $data['clientId'] ?? null;

        return new self(
            \is_string($clientId) && $clientId !== ''
                ? new ClientIdentity(
                    $clientId,
                    \is_string($data['sessionId'] ?? null) ? $data['sessionId'] : null,
                    ($data['adUserDataGranted'] ?? false) === true,
                )
                : null,
            ($data['purchaseTracked'] ?? false) === true,
            ($data['refundSent'] ?? false) === true,
        );
    }

    public function withIdentity(ClientIdentity $identity): self
    {
        return new self($identity, $this->purchaseTracked, $this->refundSent);
    }

    public function withPurchaseTracked(): self
    {
        return new self($this->identity, true, $this->refundSent);
    }

    public function withRefundSent(): self
    {
        return new self($this->identity, $this->purchaseTracked, true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toCustomField(): array
    {
        return [
            'clientId' => $this->identity?->clientId,
            'sessionId' => $this->identity?->sessionId,
            'adUserDataGranted' => $this->identity?->adUserDataGranted ?? false,
            'purchaseTracked' => $this->purchaseTracked,
            'refundSent' => $this->refundSent,
        ];
    }
}
