<?php declare(strict_types=1);

namespace Shop4GoogleTagManager\Struct;

use Shopware\Core\Framework\Struct\Struct;

class DataLayerEvent extends Struct
{
    public const ONCE_KEY = '_once';

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        public readonly string $event,
        public readonly array $data = [],
        public readonly ?string $onceKey = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function with(string $event, array $data): self
    {
        return new self($event, $data, $this->onceKey);
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $data = $this->data;
        unset($data['event'], $data[self::ONCE_KEY]);

        $serialized = array_merge(['event' => $this->event], $data);
        if ($this->onceKey !== null) {
            $serialized[self::ONCE_KEY] = $this->onceKey;
        }

        return $serialized;
    }
}
