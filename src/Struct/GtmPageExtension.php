<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Struct;

use Shopware\Core\Framework\Struct\Struct;

class GtmPageExtension extends Struct
{
    public const EXTENSION_NAME = 's4gtm';

    /** @var list<DataLayerEvent> */
    protected array $events = [];

    /** @var list<DataLayerEvent> */
    protected array $orderSubmitEvents = [];

    /** @var array<string, mixed> */
    protected array $enhancedConversion = [];

    protected ?string $listItemCategory = null;

    public function addEvent(DataLayerEvent $event): void
    {
        $this->events[] = $event;
    }

    public function addOrderSubmitEvent(DataLayerEvent $event): void
    {
        $this->orderSubmitEvents[] = $event;
    }

    /**
     * @param array<string, mixed> $enhancedConversion
     */
    public function setEnhancedConversion(array $enhancedConversion): void
    {
        $this->enhancedConversion = $enhancedConversion;
    }

    public function setListItemCategory(?string $listItemCategory): void
    {
        $this->listItemCategory = $listItemCategory;
    }

    public function getListItemCategory(): ?string
    {
        return $this->listItemCategory;
    }

    /**
     * @return list<DataLayerEvent>
     */
    public function getEvents(): array
    {
        return $this->events;
    }

    /**
     * @return list<DataLayerEvent>
     */
    public function getOrderSubmitEvents(): array
    {
        return $this->orderSubmitEvents;
    }

    public function hasContent(): bool
    {
        return $this->events !== [] || $this->orderSubmitEvents !== [] || $this->enhancedConversion !== [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getSerializedEvents(): array
    {
        return $this->serialize($this->events);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getSerializedOrderSubmitEvents(): array
    {
        return $this->serialize($this->orderSubmitEvents);
    }

    /**
     * @return array<string, mixed>
     */
    public function getEnhancedConversion(): array
    {
        return $this->enhancedConversion;
    }

    /**
     * @param list<DataLayerEvent> $events
     *
     * @return list<array<string, mixed>>
     */
    private function serialize(array $events): array
    {
        return array_map(static fn (DataLayerEvent $event): array => $event->jsonSerialize(), $events);
    }
}
