<?php

declare(strict_types=1);

namespace App\Cart;

use DateTimeImmutable;

final readonly class CartQuery
{
    /**
     * @param list<CartLine> $items
     */
    public function __construct(
        public bool $registered,
        public ?string $promoCode,
        public string $deliveryType,
        public array $items,
        public DateTimeImmutable $calculatedAt,
    ) {
    }
}
