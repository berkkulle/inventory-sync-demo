<?php
declare(strict_types=1);

namespace Demo;

use InvalidArgumentException;

final readonly class StockEvent
{
    private function __construct(
        public string $supplier,
        public string $eventId,
        public string $sku,
        public int $revision,
        public int $quantity,
        public int $unitPriceCents,
    ) {}

    public static function fromArray(array $data): self
    {
        foreach (['supplier', 'event_id', 'sku'] as $key) {
            if (!isset($data[$key]) || !is_string($data[$key]) ||
                !preg_match('/\A[A-Za-z0-9_.:-]{1,80}\z/', $data[$key])) {
                throw new InvalidArgumentException("Invalid identifier: $key");
            }
        }
        foreach (['revision', 'quantity', 'unit_price_cents'] as $key) {
            if (!isset($data[$key]) || !is_int($data[$key]) ||
                $data[$key] < ($key === 'revision' ? 1 : 0) ||
                $data[$key] > 2_147_483_647) {
                throw new InvalidArgumentException("Invalid integer: $key");
            }
        }
        return new self($data['supplier'], $data['event_id'], $data['sku'],
            $data['revision'], $data['quantity'], $data['unit_price_cents']);
    }

    public function payload(): array
    {
        return [
            'supplier' => $this->supplier, 'event_id' => $this->eventId,
            'sku' => $this->sku, 'revision' => $this->revision,
            'quantity' => $this->quantity, 'unit_price_cents' => $this->unitPriceCents,
        ];
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this->payload(), JSON_THROW_ON_ERROR));
    }
}
