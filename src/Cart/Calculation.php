<?php

declare(strict_types=1);

namespace App\Cart;

use DateTimeImmutable;
use DateTimeInterface;

final readonly class Calculation
{
    /**
     * @param list<array<string, mixed>> $items
     * @param array<string, mixed>|null $gift
     * @param array<string, mixed> $delivery
     * @param list<array<string, mixed>> $payments
     */
    public function __construct(
        public DateTimeImmutable $calculatedAt,
        public bool $registered,
        public int $registeredDiscountPercent,
        public array $items,
        public ?array $gift,
        public ?array $promo,
        public int $subtotalBeforeDiscounts,
        public int $subtotal,
        public int $discountTotal,
        public array $delivery,
        public int $total,
        public array $payments,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'currency' => 'RUB',
            'calculated_at' => $this->calculatedAt->format(DateTimeInterface::ATOM),
            'customer' => [
                'registered' => $this->registered,
                'discount_percent' => $this->registeredDiscountPercent,
            ],
            'items' => $this->items,
            'gift' => $this->gift,
            'promo' => $this->promo,
            'subtotal_before_discounts' => $this->subtotalBeforeDiscounts,
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discountTotal,
            'delivery' => $this->delivery,
            'total' => $this->total,
            'payments' => $this->payments,
        ];
    }
}
